<?php

namespace App\Tests\Functional;

use App\Entity\Chain;
use App\Entity\TrackedAddress;
use App\Entity\Transaction;
use App\Enum\Currency;
use App\Enum\TransactionSource;
use App\Enum\TransactionStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Вебхук Crypto APIs: публічний, але з підписом (CRYPTO_APIS_CALLBACK_SECRET=test-secret у .env.test).
 * Білий список IP його не стосується: у тесті записів у білому списку немає.
 */
final class CryptoapisWebhookTest extends WebTestCase
{
    private const string SECRET = 'test-secret';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement(
            'TRUNCATE blockchain_transaction, tracked_address, chain, white_list RESTART IDENTITY CASCADE',
        );
        $chain = new Chain()->setCurrency(Currency::Bitcoin);
        $this->em->persist($chain);
        $this->em->persist(new TrackedAddress()->setAddress('bc1qour')->setChain($chain));
        $this->em->flush();
    }

    public function testUnconfirmedThenConfirmedUpdatesSameRow(): void
    {
        $this->send($this->payload('ADDRESS_COINS_TRANSACTION_UNCONFIRMED'));
        self::assertResponseIsSuccessful();

        $transaction = $this->only();
        self::assertSame(TransactionStatus::Pending, $transaction->getStatus());
        self::assertSame(TransactionSource::CryptoapisWebhook, $transaction->getSource());
        self::assertSame('0.001200000000000000', $transaction->getAmount());
        self::assertEquals(new \DateTimeImmutable('@1764000000'), $transaction->getOccurredAt());

        $this->send($this->payload('ADDRESS_COINS_TRANSACTION_CONFIRMED'));
        self::assertResponseIsSuccessful();

        $transaction = $this->only();
        self::assertSame(TransactionStatus::Confirmed, $transaction->getStatus());
        self::assertEquals(new \DateTimeImmutable('@1764000900'), $transaction->getConfirmedAt());
    }

    public function testIgnoresOutgoingAndUnknownAddresses(): void
    {
        $this->send($this->payload('ADDRESS_COINS_TRANSACTION_UNCONFIRMED', direction: 'outgoing'));
        self::assertResponseIsSuccessful();
        $this->send($this->payload('ADDRESS_COINS_TRANSACTION_UNCONFIRMED', address: 'bc1qforeign'));
        self::assertResponseIsSuccessful();

        self::assertSame(0, $this->em->getRepository(Transaction::class)->count([]));
    }

    public function testRejectsBadSignature(): void
    {
        $this->send($this->payload('ADDRESS_COINS_TRANSACTION_UNCONFIRMED'), signature: 'bad');
        self::assertResponseStatusCodeSame(401);

        $this->send($this->payload('ADDRESS_COINS_TRANSACTION_UNCONFIRMED'), signature: null);
        self::assertResponseStatusCodeSame(401);

        self::assertSame(0, $this->em->getRepository(Transaction::class)->count([]));
    }

    private function only(): Transaction
    {
        $this->em->clear();
        $all = $this->em->getRepository(Transaction::class)->findAll();
        self::assertCount(1, $all);

        return $all[0];
    }

    private function payload(string $event, string $direction = 'incoming', string $address = 'bc1qour'): string
    {
        return json_encode([
            'apiVersion' => '2023-04-25',
            'referenceId' => 'ref',
            'data' => [
                'product' => 'BLOCKCHAIN_EVENTS',
                'event' => $event,
                'item' => [
                    'blockchain' => 'bitcoin',
                    'network' => 'mainnet',
                    'address' => $address,
                    'transactionId' => 'tx-hash',
                    'amount' => '0.0012',
                    'unit' => 'BTC',
                    'direction' => $direction,
                    'firstSeenInMempoolTimestamp' => 1764000000,
                    'minedInBlock' => ['height' => 900000, 'hash' => 'block-hash', 'timestamp' => 1764000900],
                ],
            ],
        ], \JSON_THROW_ON_ERROR);
    }

    private function send(string $body, ?string $signature = ''): void
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $signature) {
            $server['HTTP_X_SIGNATURE'] = '' === $signature ? hash_hmac('sha256', $body, self::SECRET) : $signature;
        }
        $this->client->request('POST', '/api/webhooks/cryptoapis', server: $server, content: $body);
    }
}
