<?php

namespace App\Tests\Integration;

use App\Entity\Chain;
use App\Entity\TrackedAddress;
use App\Enum\Currency;
use App\Provider\Blockchain\BlockchainInfoClient;
use App\Provider\Http\ProxiedHttpClient;
use App\Repository\ProxyRepository;
use App\Repository\TransactionRepository;
use App\Transaction\TransactionIngestor;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use App\Log\SystemLogger;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * База для тестів пошуку транзакцій: чиста БД, мережа Bitcoin, фальшивий HTTP.
 */
abstract class PipelineTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;
    protected Chain $chain;
    /** @var list<array{method: string, url: string, options: array<mixed>}> */
    protected array $requests = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement(
            'TRUNCATE blockchain_transaction, transaction_rate, tracked_address, chain, price, proxy, proxy_log, cryptoapis_subscription, system_log RESTART IDENTITY CASCADE',
        );
        $this->chain = new Chain()->setCurrency(Currency::Bitcoin);
        $this->em->persist($this->chain);
        $this->em->flush();
    }

    protected function address(string $address, string $createdAt = 'now'): TrackedAddress
    {
        $tracked = new TrackedAddress()->setAddress($address)->setChain($this->chain);
        $this->em->persist($tracked);
        $this->em->flush();
        if ('now' !== $createdAt) {
            $this->em->getConnection()->executeStatement('UPDATE tracked_address SET created_at = ? WHERE id = ?', [
                new \DateTimeImmutable($createdAt)->format('Y-m-d H:i:s'), $tracked->getId(),
            ]);
            $this->em->refresh($tracked);
        }

        return $tracked;
    }

    /**
     * Фальшивий HTTP: $routes — [підрядок URL => відповідь або callable($url, $options)].
     *
     * @param array<string, MockResponse|array<mixed>|callable> $routes
     */
    protected function http(array $routes): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options) use ($routes): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];
            foreach ($routes as $needle => $response) {
                if (str_contains($method.' '.$url, $needle)) {
                    if (\is_callable($response)) {
                        $response = $response($url, $options);
                    }

                    return \is_array($response) ? new JsonMockResponse($response) : $response;
                }
            }

            return new MockResponse('{"message":"not mocked"}', ['http_code' => 404]);
        });
    }

    protected function proxied(MockHttpClient $http): ProxiedHttpClient
    {
        return new ProxiedHttpClient($http, self::getContainer()->get(ProxyRepository::class), $this->em->getConnection(), new NullLogger());
    }

    protected function blockchain(MockHttpClient $http): BlockchainInfoClient
    {
        return new BlockchainInfoClient($this->proxied($http));
    }

    protected function ingestor(): TransactionIngestor
    {
        return new TransactionIngestor(
            $this->em,
            self::getContainer()->get(ManagerRegistry::class),
            $this->transactions(),
            new NullLogger(),
            $this->systemLog(),
        );
    }

    protected function systemLog(): SystemLogger
    {
        return self::getContainer()->get(SystemLogger::class);
    }

    /**
     * @return list<array{level: string, channel: string, message: string}>
     */
    protected function systemLogs(): array
    {
        return $this->em->getConnection()->fetchAllAssociative('SELECT level, channel, message FROM system_log ORDER BY id');
    }

    protected function transactions(): TransactionRepository
    {
        return self::getContainer()->get(TransactionRepository::class);
    }
}
