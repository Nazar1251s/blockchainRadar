<?php

namespace App\Tests\Integration;

use App\Entity\CryptoapisSubscription;
use App\Provider\Cryptoapis\CryptoapisClient;
use App\Repository\ChainRepository;
use App\Repository\CryptoapisSubscriptionRepository;
use App\Repository\TrackedAddressRepository;
use App\Transaction\Cryptoapis\SubscriptionSync;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Підписки Crypto APIs: створення, ліміт (видалити найстарішу), прибирання підписок видалених адрес.
 */
final class SubscriptionSyncTest extends PipelineTestCase
{
    private int $created = 0;

    public function testCreatesBothSubscriptionsAndHandlesLimit(): void
    {
        $old = $this->address('bc1qold');
        $this->em->persist(new CryptoapisSubscription($old, CryptoapisSubscription::COINS_CONFIRMED, 'ref-old', 'x'));
        $this->em->persist(new CryptoapisSubscription($old, CryptoapisSubscription::COINS_UNCONFIRMED, 'ref-old2', 'x'));
        $this->em->flush();
        $new = $this->address('bc1qnew');

        $limitOnce = true;
        $sync = $this->sync($this->http([
            'POST https://rest.cryptoapis.io/blockchain-events/bitcoin/mainnet/' => function () use (&$limitOnce) {
                if ($limitOnce) {
                    $limitOnce = false;

                    return new JsonMockResponse(['error' => ['code' => SubscriptionSync::LIMIT_REACHED, 'message' => 'limit']], ['http_code' => 409]);
                }

                return ['data' => ['item' => ['referenceId' => 'ref-'.++$this->created, 'isActive' => true]]];
            },
            'DELETE' => new JsonMockResponse(['data' => ['item' => []]]),
        ]));

        self::assertSame(['created' => 2, 'removed' => 0, 'errors' => 0], $sync->sync());

        $refs = array_map(fn (CryptoapisSubscription $s) => $s->getReferenceId(), $this->repo()->findAll());
        self::assertNotContains('ref-old', $refs, 'Найстарішу підписку видалено через ліміт');
        self::assertSame(2, $this->repo()->count(['trackedAddress' => $new]));
        self::assertSame(1, $this->repo()->count(['trackedAddress' => $old]));

        $deletes = array_values(array_filter($this->requests, fn ($r) => 'DELETE' === $r['method']));
        self::assertCount(1, $deletes);
        self::assertStringEndsWith('/blockchain-events/bitcoin/mainnet/ref-old', (string) strtok($deletes[0]['url'], '?'));
        $create = array_values(array_filter($this->requests, fn ($r) => 'POST' === $r['method']))[0];
        self::assertContains('X-API-Key: token', $create['options']['headers']);
        self::assertStringContainsString('https:\\/\\/radar.example\\/api\\/webhooks\\/cryptoapis', $create['options']['body']);

        // Наступний запуск відновлює підписку, якої тепер бракує старій адресі
        self::assertSame(['created' => 1, 'removed' => 0, 'errors' => 0], $sync->sync());
        self::assertSame(2, $this->repo()->count(['trackedAddress' => $old]));
    }

    public function testRemovesSubscriptionsOfDeletedAddresses(): void
    {
        $tracked = $this->address('bc1qgone');
        $this->em->persist(new CryptoapisSubscription($tracked, CryptoapisSubscription::COINS_CONFIRMED, 'ref-gone', 'x'));
        $this->em->flush();
        $this->em->getConnection()->executeStatement('DELETE FROM tracked_address');
        $this->em->clear();

        $result = $this->sync($this->http(['DELETE' => new JsonMockResponse([])]))->sync();

        self::assertSame(1, $result['removed']);
        self::assertSame(0, $this->repo()->count([]));
    }

    public function testDisabledWithoutToken(): void
    {
        $this->address('bc1qnew');
        $sync = $this->sync($this->http([]), token: '');

        self::assertSame(['created' => 0, 'removed' => 0, 'errors' => 0], $sync->sync());
        self::assertSame([], $this->requests);
    }

    private function sync(MockHttpClient $http, string $token = 'token'): SubscriptionSync
    {
        $container = self::getContainer();

        return new SubscriptionSync(
            $this->em,
            new CryptoapisClient($http, $token, '2', 'mainnet', ''),
            $container->get(ChainRepository::class),
            $container->get(TrackedAddressRepository::class),
            $this->repo(),
            $container->get(UrlGeneratorInterface::class),
            $this->systemLog(),
            'https://radar.example',
        );
    }

    private function repo(): CryptoapisSubscriptionRepository
    {
        return self::getContainer()->get(CryptoapisSubscriptionRepository::class);
    }
}
