<?php

namespace App\Tests\Integration;

use App\Entity\Price;
use App\Entity\Proxy;
use App\Entity\Transaction;
use App\Enum\Provider;
use App\Enum\ProxyType;
use App\Enum\TransactionSource;
use App\Enum\TransactionStage;
use App\Enum\TransactionStatus;
use App\Provider\Blockchair\BlockchairClient;
use App\Provider\Cryptoapis\CryptoapisClient;
use App\Provider\ProviderException;
use App\Repository\ChainRepository;
use App\Repository\PriceRepository;
use App\Repository\TrackedAddressRepository;
use App\Tests\Unit\BlockchainTxTest;
use App\Transaction\AddressPoller;
use App\Transaction\StatusChecker;
use App\Transaction\TransactionEnricher;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Проксі, опитування адрес, перевірка статусу, курси.
 */
final class BlockchainPipelineTest extends PipelineTestCase
{
    public function testProxyRotationAndLog(): void
    {
        $bad = $this->proxy('10.0.0.1');
        $good = $this->proxy('10.0.0.2', login: 'user', password: 'p@ss');
        $this->proxy('10.0.0.3', active: false);

        $client = $this->proxied($this->http([
            'blockchain.info/ticker' => fn (string $url, array $options) => str_contains($options['proxy'], '10.0.0.1')
                ? new MockResponse('busy', ['http_code' => 503])
                : ['USD' => ['last' => 60000.5]],
        ]));

        self::assertSame(['USD' => ['last' => 60000.5]], $client->getJson('https://blockchain.info/ticker'));
        self::assertSame('http://10.0.0.1:8080', $this->requests[0]['options']['proxy']);
        self::assertSame('http://user:p%40ss@10.0.0.2:8080', $this->requests[1]['options']['proxy']);
        self::assertCount(2, $this->requests);

        $logs = $this->em->getConnection()->fetchAllAssociative('SELECT proxy_id, ok, status_code FROM proxy_log ORDER BY id');
        self::assertEquals([
            ['proxy_id' => $bad->getId(), 'ok' => false, 'status_code' => 503],
            ['proxy_id' => $good->getId(), 'ok' => true, 'status_code' => 200],
        ], $logs);
        $this->em->refresh($bad);
        self::assertFalse($bad->getLastRequestOk());
        self::assertSame('HTTP 503', $bad->getLastError());
    }

    public function testWithoutProxiesGoesDirectAndDoesNotRetryClientErrors(): void
    {
        $client = $this->proxied($this->http([]));

        try {
            $client->getJson('https://blockchain.info/rawtx/x');
            self::fail('Очікувалась помилка');
        } catch (ProviderException $e) {
            self::assertSame(404, $e->statusCode);
        }
        self::assertCount(1, $this->requests);
        self::assertArrayNotHasKey('proxy', array_filter($this->requests[0]['options']));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM proxy_log WHERE proxy_id IS NULL'));
    }

    public function testPollerRecordsIncomingTransactions(): void
    {
        $our = $this->address('1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa');
        $this->address('не-адреса');

        $poller = $this->poller($this->http([
            'multiaddr' => ['txs' => [
                ['time' => time() - 600] + BlockchainTxTest::tx(outputs: [[(string) $our->getAddress(), 150000]], fee: 1000, blockHeight: 1, hash: 'in'),
                BlockchainTxTest::tx(inputs: [['addr' => (string) $our->getAddress(), 'value' => 5]], hash: 'out'),
                // Набагато старіша за адресу — історію не тягнемо
                ['time' => time() - 86400 * 30] + BlockchainTxTest::tx(outputs: [[(string) $our->getAddress(), 1]], hash: 'old'),
            ]],
        ]));

        $result = $poller->poll();

        self::assertSame(['addresses' => 1, 'transactions' => 1, 'errors' => 0], $result);
        self::assertStringNotContainsString(rawurlencode('не-адреса'), $this->requests[0]['url']);
        $transaction = $this->transactions()->findOneBy(['hash' => 'in']);
        self::assertNotNull($transaction);
        self::assertSame(TransactionStatus::Confirmed, $transaction->getStatus());
        self::assertSame(TransactionSource::BlockchainPoll, $transaction->getSource());
        self::assertSame('0.00150000', $transaction->getAmount());
        self::assertSame('bc1qsender', $transaction->getFromAddress());
        self::assertSame(1, $this->transactions()->count([]));
        $this->em->refresh($our);
        self::assertNotNull($our->getTransactionsCheckedAt());
    }

    public function testStatusCheckConfirmsOrPostpones(): void
    {
        $tracked = $this->address('bc1qour');
        $confirmed = $this->pending($tracked, 'will-confirm');
        $unknown = $this->pending($tracked, 'unknown');

        $checker = new StatusChecker($this->em, $this->transactions(), $this->blockchain($this->http([
            'rawtx/will-confirm' => BlockchainTxTest::tx(outputs: [['bc1qour', 50000]], blockHeight: 10, hash: 'will-confirm'),
        ])), $this->ingestor(), $this->systemLog());

        $now = new \DateTimeImmutable();
        self::assertSame(2, $checker->checkDue(10, $now));

        $this->em->refresh($confirmed);
        self::assertSame(TransactionStatus::Confirmed, $confirmed->getStatus());
        self::assertNull($confirmed->getNextStatusCheckAt());

        $this->em->refresh($unknown);
        self::assertSame(TransactionStatus::Pending, $unknown->getStatus());
        self::assertSame(1, $unknown->getStatusCheckCount());
        self::assertSame($now->modify('+20 minutes')->getTimestamp(), $unknown->getNextStatusCheckAt()?->getTimestamp());
    }

    public function testEnricherUsesStoredPriceAndBlockchair(): void
    {
        $transaction = $this->pending($this->address('bc1qour'), 'h', amount: '0.5');
        $transaction->setOccurredAt(new \DateTimeImmutable('-30 minutes'))->setFee('0.0001');
        $this->em->persist(new Price(Price::BTC_USD, '60000', new \DateTimeImmutable('-31 minutes')));
        $this->em->persist(new Price(Price::BTC_USD, '70000', new \DateTimeImmutable('-40 minutes')));
        $this->em->flush();

        $enricher = $this->enricher($this->http([
            'blockchair.com/bitcoin/stats' => ['data' => ['market_price_usd' => 61000]],
        ]), $this->cryptoapis(''));

        self::assertSame(1, $enricher->enrichPending());

        $transaction = $this->reload($transaction);
        self::assertNotNull($transaction->getPendingEnrichedAt());
        $blockchain = $transaction->rate(Provider::Blockchain, TransactionStage::Pending);
        self::assertSame('60000.000000000000000000', $blockchain->getRateUsd());
        self::assertSame('30000.000000000000000000', $blockchain->getAmountUsd());
        self::assertSame('6.000000000000000000', $blockchain->getFeeUsd());
        self::assertSame('30500.000000000000000000', $transaction->rate(Provider::Blockchair, TransactionStage::Pending)->getAmountUsd());
        self::assertCount(2, $transaction->getRates());
    }

    public function testEnricherWithCryptoapis(): void
    {
        $transaction = $this->pending($this->address('bc1qour'), 'h', amount: '0.5');
        $transaction->setFromAddress('mixer');
        $this->em->flush();

        $cryptoapis = $this->cryptoapis('token', $this->http([
            'exchange-rates' => ['data' => ['item' => ['rate' => '62000.1']]],
            '/transactions/utxo/bitcoin/mainnet/h' => ['data' => ['item' => [
                'fee' => ['amount' => '0.00012'],
                'senders' => [['address' => 'bc1qreal'], ['address' => 'bc1qreal']],
            ]]],
        ]));
        $enricher = $this->enricher($this->http([
            'blockchain.info/ticker' => ['USD' => ['last' => 60000]],
            'blockchair.com' => new MockResponse('down', ['http_code' => 500]),
        ]), $cryptoapis);

        $enricher->enrichPending();

        $transaction = $this->reload($transaction);
        self::assertSame('0.000120000000000000', $transaction->getFee());
        self::assertSame('bc1qreal', $transaction->getFromAddress());
        self::assertSame('62000.100000000000000000', $transaction->rate(Provider::Cryptoapis, TransactionStage::Pending)->getRateUsd());
        self::assertSame('7.44', rtrim(rtrim((string) $transaction->rate(Provider::Cryptoapis, TransactionStage::Pending)->getFeeUsd(), '0'), '.'));
        // blockchair не відповів, але інші курси є: етап закрито з позначкою в історії
        self::assertNotNull($transaction->getPendingEnrichedAt());
        self::assertStringContainsString('blockchair', json_encode($transaction->getMessageHistory(), \JSON_UNESCAPED_UNICODE));
    }

    public function testEnricherSkipsCryptoapisDetailsWhenFeeAndSenderKnown(): void
    {
        $transaction = $this->pending($this->address('bc1qour'), 'h', amount: '0.5');
        $transaction->setFee('0.0001')->setFromAddress('bc1qsender')->setStatus(TransactionStatus::Confirmed)
            ->setConfirmedAt(new \DateTimeImmutable())->setConfirmedAmount('0.5');
        $this->em->flush();

        $cryptoapis = $this->cryptoapis('token', $this->http([
            'exchange-rates' => ['data' => ['item' => ['rate' => '62000']]],
        ]));
        $enricher = $this->enricher($this->http([
            'blockchain.info/ticker' => ['USD' => ['last' => 60000]],
            'blockchair.com/bitcoin/stats' => ['data' => ['market_price_usd' => 61000]],
        ]), $cryptoapis);

        self::assertSame(2, $enricher->enrichPending());

        $transaction = $this->reload($transaction);
        self::assertNotNull($transaction->getPendingEnrichedAt());
        self::assertNotNull($transaction->getConfirmedEnrichedAt());
        // Комісія підтвердження береться з етапу очікування
        self::assertSame('0.000100000000000000', $transaction->getConfirmedFee());
        $details = array_filter($this->requests, static fn (array $r): bool => str_contains($r['url'], '/transactions/utxo/'));
        self::assertSame([], $details, 'Комісія й відправник відомі — платний запит деталей не потрібен');
    }

    public function testEnricherRetriesLaterWhenNoRates(): void
    {
        $transaction = $this->pending($this->address('bc1qour'), 'h');
        $enricher = $this->enricher($this->http([]), $this->cryptoapis(''));

        $enricher->enrichPending();

        $this->em->refresh($transaction);
        self::assertNull($transaction->getPendingEnrichedAt());
    }

    /** Свіжі дані з БД (курси — окремі сутності, refresh транзакції їх не перечитує) */
    private function reload(Transaction $transaction): Transaction
    {
        $id = $transaction->getId();
        $this->em->clear();

        return $this->em->find(Transaction::class, $id);
    }

    private function proxy(string $host, bool $active = true, ?string $login = null, ?string $password = null): Proxy
    {
        $proxy = new Proxy()->setHost($host)->setPort(8080)->setType(ProxyType::Http)
            ->setLogin($login)->setPassword($password)->setActive($active);
        $this->em->persist($proxy);
        $this->em->flush();

        return $proxy;
    }

    private function pending(\App\Entity\TrackedAddress $tracked, string $hash, string $amount = '0.0005'): Transaction
    {
        $transaction = new Transaction()
            ->setTrackedAddress($tracked)
            ->setHash($hash)
            ->setAmount($amount)
            ->setValid(true)
            ->setNextStatusCheckAt(new \DateTimeImmutable('-1 minute'));
        $this->em->persist($transaction);
        $this->em->flush();

        return $transaction;
    }

    private function poller(MockHttpClient $http): AddressPoller
    {
        $container = self::getContainer();

        return new AddressPoller(
            $this->em,
            $container->get(ChainRepository::class),
            $container->get(TrackedAddressRepository::class),
            $this->blockchain($http),
            $this->ingestor(),
            $this->systemLog(),
            pauseSeconds: 0,
        );
    }

    private function enricher(MockHttpClient $http, CryptoapisClient $cryptoapis): TransactionEnricher
    {
        return new TransactionEnricher(
            $this->em,
            $this->transactions(),
            self::getContainer()->get(PriceRepository::class),
            $this->blockchain($http),
            new BlockchairClient($this->proxied($http)),
            $cryptoapis,
            $this->systemLog(),
        );
    }

    private function cryptoapis(string $token, ?MockHttpClient $http = null): CryptoapisClient
    {
        return new CryptoapisClient($http ?? $this->http([]), $token, '2', 'mainnet', '');
    }
}
