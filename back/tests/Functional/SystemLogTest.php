<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\WhiteList;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Системні логи: що записується (вхід, зміни через API, збої команд) і фільтри GET /api/system_logs.
 */
final class SystemLogTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement('TRUNCATE system_log, proxy, white_list, "user" RESTART IDENTITY CASCADE');
        $this->em->persist(new WhiteList()->setIp('127.0.0.1'));
        $this->em->persist($this->user('admin@test.local', ['ROLE_ADMIN']));
        $this->em->persist($this->user('user@test.local', []));
        $this->em->flush();
    }

    public function testLoginsAreLogged(): void
    {
        $this->login('admin@test.local', 'wrong');
        self::assertResponseStatusCodeSame(401);
        $this->login('admin@test.local');

        $logs = $this->logs();
        self::assertSame(['warning', 'auth', 'Невдала спроба входу: admin@test.local', 'admin@test.local', '127.0.0.1'], array_values($logs[0]));
        self::assertSame(['success', 'auth', 'Вхід у систему', 'admin@test.local', '127.0.0.1'], array_values($logs[1]));
        // Наступні запити з JWT — не нові входи
        $this->client->request('GET', '/api/me');
        self::assertCount(2, $this->logs());
    }

    public function testApiChangesAreLogged(): void
    {
        $this->login('admin@test.local');

        $created = $this->call('POST', '/api/proxies', ['host' => '10.0.0.1', 'port' => 3128, 'type' => 'http']);
        self::assertResponseStatusCodeSame(201);
        $this->call('POST', '/api/proxies', ['host' => '', 'port' => 0, 'type' => 'http']);
        self::assertResponseStatusCodeSame(422);
        $this->call('DELETE', $created['@id']);
        self::assertResponseStatusCodeSame(204);
        // Читання не пишеться
        $this->client->request('GET', '/api/proxies');

        $logs = \array_slice($this->logs(), 1);
        self::assertSame(['success', 'admin', 'Створено: проксі #'.$created['id'], 'admin@test.local', '127.0.0.1'], array_values($logs[0]));
        self::assertSame('warning', $logs[1]['level']);
        self::assertStringStartsWith('Не вдалося: Створено: проксі — host: Вкажи адресу проксі.', $logs[1]['message']);
        self::assertSame('Видалено: проксі #'.$created['id'], $logs[2]['message']);
        self::assertCount(3, $logs);
    }

    public function testFailedCommandIsLogged(): void
    {
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);

        $exitCode = new ApplicationTester($application)->run(['command' => 'app:white-list:add', 'ip' => 'not-an-ip']);

        self::assertNotSame(0, $exitCode);
        $log = $this->logs()[0];
        self::assertSame(['error', 'system'], [$log['level'], $log['channel']]);
        self::assertSame("Команда app:white-list:add завершилась з кодом {$exitCode}", $log['message']);
    }

    public function testRejectedReadsAreNotErrors(): void
    {
        // Без входу: AccessDenied перетворюється на 401 — це не збій сервера
        $this->client->request('GET', '/api/system_logs');
        self::assertResponseStatusCodeSame(401);

        self::assertSame([], $this->logs());
    }

    public function testListRequiresAdmin(): void
    {
        $this->login('user@test.local');

        $this->client->request('GET', '/api/system_logs');

        self::assertResponseStatusCodeSame(403);
    }

    public function testFilters(): void
    {
        $this->login('admin@test.local', 'wrong');
        $this->login('admin@test.local');
        $connection = $this->em->getConnection();
        $connection->insert('system_log', ['level' => 'error', 'channel' => 'system', 'message' => 'Старий збій', 'created_at' => '2026-01-01 10:00:00']);

        self::assertSame(['Вхід у систему', 'Невдала спроба входу: admin@test.local', 'Старий збій'], $this->messages(''));
        self::assertSame(['Невдала спроба входу: admin@test.local'], $this->messages('?level=warning'));
        self::assertSame(['Старий збій'], $this->messages('?channel=system'));
        self::assertSame(['Невдала спроба входу: admin@test.local'], $this->messages('?message=невдала'));
        self::assertSame(['Старий збій'], $this->messages('?createdAt[before]=2026-01-02'));
        self::assertSame(['Вхід у систему', 'Невдала спроба входу: admin@test.local'], $this->messages('?createdAt[after]=2026-01-02'));
    }

    /**
     * @return list<string>
     */
    private function messages(string $query): array
    {
        $this->client->request('GET', '/api/system_logs'.$query);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return array_column($data['member'], 'message');
    }

    /**
     * @return list<array{level: string, channel: string, message: string, user_email: ?string, ip: ?string}>
     */
    private function logs(): array
    {
        return $this->em->getConnection()->fetchAllAssociative('SELECT level, channel, message, user_email, ip FROM system_log ORDER BY id');
    }

    private function login(string $email, string $password = 'secret'): void
    {
        $this->client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => $email,
            'password' => $password,
        ]));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $uri, array $body = []): array
    {
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/ld+json'], content: $body ? json_encode($body) : null);

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    /**
     * @param list<string> $roles
     */
    private function user(string $email, array $roles): User
    {
        $user = new User()->setEmail($email)->setRoles($roles);
        $user->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret'));

        return $user;
    }
}
