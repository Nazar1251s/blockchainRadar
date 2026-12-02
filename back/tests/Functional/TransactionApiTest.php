<?php

namespace App\Tests\Functional;

use App\Entity\Chain;
use App\Entity\TrackedAddress;
use App\Entity\Transaction;
use App\Entity\User;
use App\Entity\WhiteList;
use App\Enum\Currency;
use App\Enum\Provider;
use App\Enum\TransactionStage;
use App\Enum\TransactionStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * API транзакцій: читання, фільтри, ручне підтвердження.
 */
final class TransactionApiTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Chain $chain;
    private TrackedAddress $tracked;
    private TrackedAddress $other;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement(
            'TRUNCATE blockchain_transaction, tracked_address, chain, white_list, "user" RESTART IDENTITY CASCADE',
        );

        // Білий список у тестах увімкнений: KernelBrowser ходить з 127.0.0.1
        $this->em->persist(new WhiteList()->setIp('127.0.0.1'));

        $this->chain = new Chain()->setCurrency(Currency::Bitcoin);
        $this->tracked = new TrackedAddress()->setAddress('bc1qtracked')->setChain($this->chain);
        $this->em->persist($this->chain);
        $this->other = new TrackedAddress()->setAddress('bc1qother')->setChain($this->chain);
        $this->em->persist($this->tracked);
        $this->em->persist($this->other);
        $this->em->flush();
    }

    public function testRequiresAdmin(): void
    {
        $this->loginAs([]);

        $this->client->request('GET', '/api/transactions');

        self::assertResponseStatusCodeSame(403);
    }

    public function testListIsShortAndItemHasDetails(): void
    {
        $transaction = $this->createTransaction('aaa');
        $this->loginAs(['ROLE_ADMIN']);

        $this->client->request('GET', '/api/transactions');
        self::assertResponseIsSuccessful();
        $item = $this->json()['member'][0];
        self::assertSame('aaa', $item['hash']);
        self::assertSame('pending', $item['status']);
        self::assertSame('/api/tracked_addresses/'.$this->tracked->getId(), $item['trackedAddress']);
        self::assertSame('bc1qtracked', $item['address']);
        self::assertSame('manual', $item['source']);
        self::assertSame('BTC', $item['symbol']);
        self::assertTrue($item['valid']);
        self::assertArrayNotHasKey('rates', $item);
        self::assertArrayNotHasKey('providerPayload', $item);

        $this->client->request('GET', '/api/transactions/'.$transaction->getId());
        self::assertResponseIsSuccessful();
        $details = $this->json();
        self::assertSame(['raw' => true], $details['providerPayload']);
        self::assertCount(2, $details['rates']);
        self::assertSame('blockchain', $details['rates'][0]['provider']);
        self::assertSame('pending', $details['rates'][0]['stage']);
        self::assertSame('60000.000000000000000000', $details['rates'][1]['rateUsd']);
    }

    public function testFilters(): void
    {
        $this->createTransaction('hash-pending');
        $this->createTransaction('hash-invalid', TransactionStatus::Invalid);
        $this->createTransaction('other', trackedAddress: false, valid: false);
        $this->loginAs(['ROLE_ADMIN']);

        self::assertSame(['hash-invalid'], $this->hashes('status=invalid'));
        self::assertSame(['hash-invalid', 'hash-pending'], $this->hashes('hash=hash-'));
        self::assertSame(
            ['hash-invalid', 'hash-pending'],
            $this->hashes('trackedAddress=/api/tracked_addresses/'.$this->tracked->getId()),
        );
        self::assertSame(['other'], $this->hashes('valid=false'));
        self::assertSame(['manual'], array_unique(array_column($this->json()['member'], 'source')));
        self::assertSame([], $this->hashes('source=blockchain_poll'));
    }

    public function testConfirmManually(): void
    {
        $transaction = $this->createTransaction('aaa', TransactionStatus::Invalid);
        $this->loginAs(['ROLE_ADMIN']);

        $this->client->request('POST', '/api/transactions/'.$transaction->getId().'/confirm');

        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame('confirmed', $data['status']);
        self::assertTrue($data['manuallyConfirmed']);
        self::assertArrayHasKey('statusUpdatedAt', $data);
        self::assertArrayNotHasKey('nextStatusCheckAt', $data);

        $this->client->request('POST', '/api/transactions/'.$transaction->getId().'/confirm');
        self::assertResponseStatusCodeSame(409);
    }

    public function testCannotBeCreatedOrEdited(): void
    {
        $transaction = $this->createTransaction('aaa');
        $this->loginAs(['ROLE_ADMIN']);

        $this->client->request('POST', '/api/transactions', server: ['CONTENT_TYPE' => 'application/ld+json'], content: '{}');
        self::assertResponseStatusCodeSame(405);

        $this->client->request('PATCH', '/api/transactions/'.$transaction->getId(), server: [
            'CONTENT_TYPE' => 'application/merge-patch+json',
        ], content: '{"status":"confirmed"}');
        self::assertResponseStatusCodeSame(405);

        $this->client->request('DELETE', '/api/transactions/'.$transaction->getId());
        self::assertResponseStatusCodeSame(405);
    }

    public function testTrackedAddressWithTransactionsCannotBeDeleted(): void
    {
        $this->createTransaction('aaa');
        $this->loginAs(['ROLE_ADMIN']);

        $this->client->request('DELETE', '/api/tracked_addresses/'.$this->tracked->getId());

        self::assertResponseStatusCodeSame(409);
    }

    private function createTransaction(
        string $hash,
        TransactionStatus $status = TransactionStatus::Pending,
        bool $trackedAddress = true,
        bool $valid = true,
    ): Transaction {
        $transaction = new Transaction()
            ->setTrackedAddress($trackedAddress ? $this->tracked : $this->other)
            ->setHash($hash)
            ->setStatus($status)
            ->setValid($valid)
            ->setProviderPayload(['raw' => true]);
        $transaction->rate(Provider::Cryptoapis, TransactionStage::Pending)->setRateUsd('60000');
        $transaction->rate(Provider::Blockchain, TransactionStage::Pending)->setRateUsd('60001');

        $this->em->persist($transaction);
        $this->em->flush();

        return $transaction;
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
     * @return list<string>
     */
    private function hashes(string $query): array
    {
        $this->client->request('GET', '/api/transactions?'.$query);
        self::assertResponseIsSuccessful();
        $hashes = array_column($this->json()['member'], 'hash');
        sort($hashes);

        return $hashes;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
