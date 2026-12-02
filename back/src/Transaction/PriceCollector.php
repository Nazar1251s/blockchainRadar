<?php

namespace App\Transaction;

use App\Entity\Price;
use App\Provider\Blockchain\BlockchainInfoClient;
use App\Repository\PriceRepository;
use App\Repository\ProxyLogRepository;
use App\Repository\SystemLogRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Курс BTC з blockchain.info/ticker у таблицю price (BlockchainPriceBtc у старому проєкті) і чистка старих даних.
 */
class PriceCollector
{
    public const string KEEP = '-7 days';

    /** Системні логи — довше: щоб розібратися з інцидентом, буває потрібен місяць історії */
    public const string KEEP_SYSTEM_LOGS = '-30 days';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BlockchainInfoClient $blockchain,
        private readonly PriceRepository $prices,
        private readonly ProxyLogRepository $proxyLogs,
        private readonly SystemLogRepository $systemLogs,
    ) {
    }

    public function collect(): Price
    {
        $price = new Price(Price::BTC_USD, $this->blockchain->tickerUsd(), new \DateTimeImmutable());
        $this->entityManager->persist($price);
        $this->entityManager->flush();

        return $price;
    }

    /**
     * @return array{prices: int, proxyLogs: int, systemLogs: int}
     */
    public function cleanup(): array
    {
        $before = new \DateTimeImmutable(self::KEEP);

        return [
            'prices' => $this->prices->deleteOlderThan($before),
            'proxyLogs' => $this->proxyLogs->deleteOlderThan($before),
            'systemLogs' => $this->systemLogs->deleteOlderThan(new \DateTimeImmutable(self::KEEP_SYSTEM_LOGS)),
        ];
    }
}
