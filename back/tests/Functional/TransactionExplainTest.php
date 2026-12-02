<?php

namespace App\Tests\Functional;

use App\Ai\TextGenerator;
use App\Entity\Chain;
use App\Entity\TrackedAddress;
use App\Entity\Transaction;
use App\Entity\User;
use App\Entity\WhiteList;
use App\Enum\Currency;
use App\Enum\Provider;
use App\Enum\TransactionStage;
use App\Enum\TransactionStatus;
use App\Tests\Support\FakeTextGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * POST /api/transactions/{id}/explain: пояснення від моделі (тут — фейк) з кешем за вмістом.
 */
final class TransactionExplainTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private FakeTextGenerator $ai;
    private Transaction $transaction;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Один контейнер на весь тест: логін і запити бачать той самий фейк
        $this->client->disableReboot();
        $container = self::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->ai = $container->get(TextGenerator::class);
        $this->ai->enabled = true;
        $container->get('cache.app')->clear();

        $this->em->getConnection()->executeStatement(
            'TRUNCATE blockchain_transaction, tracked_address, chain, white_list, "user", system_log RESTART IDENTITY CASCADE',
        );
        $this->em->persist(new WhiteList()->setIp('127.0.0.1'));
        $chain = new Chain()->setCurrency(Currency::Bitcoin);
        $tracked = new TrackedAddress()->setAddress('bc1qtracked')->setChain($chain);
        $this->em->persist($chain);
        $this->em->persist($tracked);

        $this->transaction = new Transaction()
            ->setTrackedAddress($tracked)
            ->setHash('deadbeef')
            ->setAmount('0.5')
            ->setValid(false)
            ->setValidMessage('Транзакцію не знайдено в блокчейні');
        $this->transaction->rate(Provider::Blockchain, TransactionStage::Pending)->setRateUsd('60000');
        $this->em->persist($this->transaction);
        $this->em->flush();
    }

    public function testRequiresAdmin(): void
    {
        $this->loginAs([]);

        $this->explain();

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->ai->calls);
    }

    public function testExplainsAndCachesByContent(): void
    {
        $this->loginAs(['ROLE_ADMIN']);

        $this->explain();
        self::assertResponseIsSuccessful();
        self::assertSame('Тестове пояснення.', $this->json()['text']);
        self::assertArrayHasKey('generatedAt', $this->json());
        self::assertCount(1, $this->ai->calls);
        $prompt = $this->ai->calls[0]['user'];
        self::assertStringContainsString('deadbeef', $prompt);
        self::assertStringContainsString('Транзакцію не знайдено в блокчейні', $prompt);
        self::assertStringContainsString('60000', $prompt);

        // Ті самі дані — з кешу, без нового запиту до моделі
        $this->explain();
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->ai->calls);

        // Дані змінились — нове пояснення (сутність уже відʼєднана після запиту, тому напряму в БД)
        $this->em->getConnection()->executeStatement(
            'UPDATE blockchain_transaction SET status = ? WHERE id = ?',
            [TransactionStatus::Invalid->value, $this->transaction->getId()],
        );
        $this->explain();
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->ai->calls);
    }

    public function testLargePayloadIsCompacted(): void
    {
        // Як у blockchain.info: сотні входів із witness — сирий payload не влазить у контекст локальної моделі
        $inputs = array_fill(0, 250, ['witness' => str_repeat('ab', 107), 'prev_out' => ['addr' => 'bc1qsender', 'value' => 1000]]);
        $this->em->getConnection()->executeStatement(
            'UPDATE blockchain_transaction SET provider_payload = ? WHERE id = ?',
            [json_encode(['fee' => 20562, 'vin_sz' => 250, 'inputs' => $inputs]), $this->transaction->getId()],
        );
        $this->loginAs(['ROLE_ADMIN']);

        $this->explain();

        self::assertResponseIsSuccessful();
        $prompt = $this->ai->calls[0]['user'];
        self::assertLessThan(5000, \strlen($prompt));
        self::assertStringContainsString('"fee":20562', $prompt);
        self::assertStringContainsString('bc1qsender', $prompt);
        self::assertStringContainsString('…ще 240 з 250', $prompt);
        self::assertStringNotContainsString(str_repeat('ab', 107), $prompt);
    }

    public function testDisabled(): void
    {
        $this->ai->enabled = false;
        $this->loginAs(['ROLE_ADMIN']);

        $this->client->request('GET', '/api/me');
        self::assertFalse($this->json()['aiEnabled']);

        $this->explain();
        self::assertResponseStatusCodeSame(503);
        self::assertSame([], $this->ai->calls);

        // 5xx потрапляє в системний лог як помилка з причиною
        $log = $this->em->getConnection()->fetchAssociative("SELECT level, channel, message FROM system_log WHERE level = 'error'");
        self::assertSame(['error', 'system'], [$log['level'], $log['channel']]);
        self::assertStringContainsString('/explain: AI-пояснення вимкнено', $log['message']);
    }

    public function testMeReportsEnabled(): void
    {
        $this->loginAs(['ROLE_ADMIN']);

        $this->client->request('GET', '/api/me');

        self::assertTrue($this->json()['aiEnabled']);
    }

    private function explain(): void
    {
        $this->client->request('POST', '/api/transactions/'.$this->transaction->getId().'/explain');
    }

    /**
     * @param list<string> $roles
     */
    private function loginAs(array $roles): void
    {
        $user = new User()->setEmail('u'.uniqid().'@test.local')->setRoles($roles);
        $user->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret'));
        $this->em->persist($user);
        $this->em->flush();

        $this->client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => $user->getEmail(),
            'password' => 'secret',
        ]));
        self::assertResponseStatusCodeSame(204);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
