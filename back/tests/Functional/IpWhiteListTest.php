<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\WhiteList;
use App\Enum\WhiteListType;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Перевірка IP при вході (/api/login) і на кожному запиті з JWT.
 */
final class IpWhiteListTest extends WebTestCase
{
    private const string ADMIN = 'admin@test.local';
    private const string OTHER = 'other@test.local';
    private const string PASSWORD = 'secret';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement('TRUNCATE white_list, "user" RESTART IDENTITY CASCADE');

        $this->createUser(self::ADMIN, ['ROLE_ADMIN']);
        $this->createUser(self::OTHER);
    }

    public function testEmptyListDeniesLogin(): void
    {
        $this->login(self::ADMIN, '203.0.113.5');

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Доступ з IP 203.0.113.5 заборонено.', $this->json()['message']);
    }

    public function testWrongPasswordIsStill401AndDoesNotRevealIpCheck(): void
    {
        $this->login(self::ADMIN, '203.0.113.5', 'wrong');

        self::assertResponseStatusCodeSame(401);
        self::assertStringNotContainsString('IP', $this->json()['message']);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function ipMatches(): iterable
    {
        yield 'IPv4 точний збіг' => ['203.0.113.5', '203.0.113.5', true];
        yield 'IPv4 інша адреса' => ['203.0.113.5', '203.0.113.6', false];
        yield 'IPv4 у діапазоні' => ['203.0.113.0/24', '203.0.113.200', true];
        yield 'IPv4 поза діапазоном' => ['203.0.113.0/24', '203.0.114.1', false];
        yield 'IPv6 точний збіг' => ['2001:db8::1', '2001:db8::1', true];
        yield 'IPv6 у діапазоні' => ['2001:db8::/32', '2001:db8:abcd::5', true];
        yield 'IPv6 поза діапазоном' => ['2001:db8::/32', '2001:db9::1', false];
        yield 'IPv4-запис не пускає IPv6' => ['0.0.0.0/0', '2001:db8::1', false];
    }

    #[DataProvider('ipMatches')]
    public function testIpMatching(string $allowed, string $clientIp, bool $expected): void
    {
        $this->allow($allowed);

        $this->login(self::ADMIN, $clientIp);

        self::assertResponseStatusCodeSame($expected ? 204 : 403);
    }

    public function testEntryForOtherUserDoesNotApply(): void
    {
        $this->allow('203.0.113.5', users: [self::OTHER]);

        $this->login(self::ADMIN, '203.0.113.5');
        self::assertResponseStatusCodeSame(403);

        $this->login(self::OTHER, '203.0.113.5');
        self::assertResponseStatusCodeSame(204);
    }

    public function testEntryForUserApplies(): void
    {
        $this->allow('203.0.113.5', users: [self::OTHER, self::ADMIN]);

        $this->login(self::ADMIN, '203.0.113.5');

        self::assertResponseStatusCodeSame(204);
    }

    /**
     * @return iterable<string, array{?WhiteListType, bool}>
     */
    public static function types(): iterable
    {
        yield 'web' => [WhiteListType::Web, true];
        yield 'web і api' => [null, true];
        yield 'лише api' => [WhiteListType::Api, false];
    }

    #[DataProvider('types')]
    public function testAdminAccessIsWeb(?WhiteListType $type, bool $expected): void
    {
        $this->allow('203.0.113.5', type: $type);

        $this->login(self::ADMIN, '203.0.113.5');

        self::assertResponseStatusCodeSame($expected ? 204 : 403);
    }

    public function testForwardedForFromUntrustedClientIsIgnored(): void
    {
        $this->allow('203.0.113.5');

        $this->client->request('POST', '/api/login', server: [
            'REMOTE_ADDR' => '198.51.100.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.5',
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode(['email' => self::ADMIN, 'password' => self::PASSWORD]));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Доступ з IP 198.51.100.1 заборонено.', $this->json()['message']);
    }

    public function testMeReturnsClientIp(): void
    {
        $this->allow('203.0.113.5');
        $this->login(self::ADMIN, '203.0.113.5');

        $this->client->request('GET', '/api/me', server: ['REMOTE_ADDR' => '203.0.113.5']);

        self::assertResponseIsSuccessful();
        self::assertSame('203.0.113.5', $this->json()['ip']);
    }

    public function testSessionIsCheckedOnEveryRequest(): void
    {
        $entry = $this->allow('203.0.113.5');
        $this->login(self::ADMIN, '203.0.113.5');
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/chains', server: ['REMOTE_ADDR' => '203.0.113.5']);
        self::assertResponseIsSuccessful();

        // Той самий JWT з іншого IP
        $this->client->request('GET', '/api/chains', server: ['REMOTE_ADDR' => '198.51.100.1']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('Доступ з IP 198.51.100.1 заборонено.', $this->json()['message']);

        // Запис прибрали посеред сесії
        $this->em->remove($this->em->find(WhiteList::class, $entry->getId()));
        $this->em->flush();

        $this->client->request('GET', '/api/chains', server: ['REMOTE_ADDR' => '203.0.113.5']);
        self::assertResponseStatusCodeSame(403);
    }

    private function login(string $email, string $ip, string $password = self::PASSWORD): void
    {
        $this->client->request('POST', '/api/login', server: [
            'REMOTE_ADDR' => $ip,
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode(['email' => $email, 'password' => $password]));
    }

    /**
     * @param list<string> $users
     */
    private function allow(
        string $ip,
        ?WhiteListType $type = null,
        array $users = [],
    ): WhiteList {
        $entry = new WhiteList()->setIp($ip)->setType($type);
        foreach ($users as $email) {
            $entry->addUser($this->em->getRepository(User::class)->findOneBy(['email' => $email]));
        }

        $this->em->persist($entry);
        $this->em->flush();

        return $entry;
    }

    /**
     * @param list<string> $roles
     */
    private function createUser(string $email, array $roles = []): void
    {
        $user = new User()->setEmail($email)->setRoles($roles);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));

        $this->em->persist($user);
        $this->em->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
