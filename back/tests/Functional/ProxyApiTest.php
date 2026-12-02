<?php

namespace App\Tests\Functional;

use App\Entity\Proxy;
use App\Entity\User;
use App\Entity\WhiteList;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * API проксі: пароль лише записується, порожній пароль при зміні не стирає наявний.
 */
final class ProxyApiTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement('TRUNCATE proxy, proxy_log, white_list, "user" RESTART IDENTITY CASCADE');
        $this->em->persist(new WhiteList()->setIp('127.0.0.1'));

        $user = new User()->setEmail('admin@test.local')->setRoles(['ROLE_ADMIN']);
        $user->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret'));
        $this->em->persist($user);
        $this->em->flush();
        $this->client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => 'admin@test.local',
            'password' => 'secret',
        ]));
        self::assertResponseStatusCodeSame(204);
    }

    public function testPasswordIsWriteOnly(): void
    {
        $created = $this->call('POST', '/api/proxies', [
            'host' => ' 10.0.0.1 ',
            'port' => 3128,
            'type' => 'socks5',
            'login' => 'user',
            'password' => 'top-secret',
        ]);
        self::assertResponseStatusCodeSame(201);
        self::assertArrayNotHasKey('password', $created);
        self::assertTrue($created['passwordSet']);
        self::assertSame('10.0.0.1', $created['host']);

        $updated = $this->call('PATCH', $created['@id'], ['port' => 3129, 'password' => ''], 'application/merge-patch+json');
        self::assertResponseIsSuccessful();
        self::assertSame(3129, $updated['port']);

        $this->em->clear();
        $proxy = $this->em->find(Proxy::class, $created['id']);
        self::assertSame('top-secret', $proxy?->getPassword());
        self::assertSame('socks5://user:top-secret@10.0.0.1:3129', $proxy->toUrl());

        $list = $this->call('GET', '/api/proxies');
        self::assertStringNotContainsString('top-secret', (string) $this->client->getResponse()->getContent());
        self::assertCount(1, $list['member']);
    }

    public function testLogsAndSubscriptionsAreListed(): void
    {
        self::assertSame(0, $this->call('GET', '/api/proxy_logs')['totalItems']);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->call('GET', '/api/cryptoapis_subscriptions')['totalItems']);
        self::assertResponseIsSuccessful();
    }

    public function testValidation(): void
    {
        $this->call('POST', '/api/proxies', ['host' => '10.0.0.1', 'port' => 3128]);
        self::assertResponseStatusCodeSame(201);

        $errors = $this->call('POST', '/api/proxies', ['host' => '10.0.0.1', 'port' => 3128]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('host', $errors['violations'][0]['propertyPath']);

        $errors = $this->call('POST', '/api/proxies', ['host' => '', 'port' => 70000]);
        self::assertResponseStatusCodeSame(422);
        self::assertEqualsCanonicalizing(['host', 'port'], array_column($errors['violations'], 'propertyPath'));
    }

    /**
     * @param array<mixed>|null $body
     *
     * @return array<mixed>
     */
    private function call(string $method, string $uri, ?array $body = null, string $contentType = 'application/ld+json'): array
    {
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => $contentType, 'HTTP_ACCEPT' => 'application/ld+json'], content: null === $body ? null : json_encode($body));

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }
}
