<?php

namespace App\Transaction;

use App\Enum\LogChannel;
use App\Log\SystemLogger;
use App\Entity\Chain;
use App\Entity\TrackedAddress;
use App\Enum\Currency;
use App\Enum\Provider;
use App\Enum\TransactionSource;
use App\Provider\Blockchain\BlockchainInfoClient;
use App\Provider\Blockchain\BlockchainTx;
use App\Provider\ProviderException;
use App\Repository\ChainRepository;
use App\Repository\TrackedAddressRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Опитування адрес через blockchain.info/multiaddr (BlockchainTransactionManual у старому проєкті):
 * спершу адреси з транзакціями в очікуванні, далі по черзі решта (найдавніше опитані першими), по 17 за запит.
 */
class AddressPoller
{
    /**
     * Транзакції, старші за додавання адреси більш ніж на добу, не записуємо:
     * інакше нова адреса з історією дала б сотню старих транзакцій.
     */
    public const string HISTORY_WINDOW = '-1 day';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ChainRepository $chains,
        private readonly TrackedAddressRepository $addresses,
        private readonly BlockchainInfoClient $blockchain,
        private readonly TransactionIngestor $ingestor,
        private readonly SystemLogger $logger,
        private readonly int $pauseSeconds = 2,
    ) {
    }

    /**
     * @return array{addresses: int, transactions: int, errors: int}
     */
    public function poll(int $maxBatches = 5): array
    {
        $result = ['addresses' => 0, 'transactions' => 0, 'errors' => 0];
        $chain = $this->chains->findActive(Currency::Bitcoin);
        if (null === $chain) {
            return $result;
        }

        foreach ($this->batches($chain, $maxBatches) as $i => $batch) {
            if ($i > 0 && $this->pauseSeconds > 0) {
                sleep($this->pauseSeconds);
            }
            try {
                $result['transactions'] += $this->pollBatch($batch);
                $result['addresses'] += \count($batch);
            } catch (ProviderException $e) {
                ++$result['errors'];
                $this->logger->warning(LogChannel::Providers, 'blockchain.info multiaddr не вдався: '.$e->getMessage());
            }
        }

        return $result;
    }

    /**
     * @param list<TrackedAddress> $batch
     *
     * @return int скільки надходжень оброблено
     */
    public function pollBatch(array $batch): int
    {
        $byAddress = [];
        foreach ($batch as $address) {
            $byAddress[(string) $address->getAddress()] = $address;
        }

        $count = 0;
        // multiaddr віддає від нових до старих; записуємо хронологічно, щоб правило дублів позначало пізнішу
        foreach (array_reverse($this->blockchain->multiaddr(array_keys($byAddress))) as $raw) {
            $tx = new BlockchainTx($raw);
            $hash = $tx->hash();
            if (null === $hash) {
                continue;
            }
            foreach ($tx->incomingTo($byAddress) as $address => $amount) {
                $tracked = $byAddress[$address];
                $time = $tx->time();
                $since = ($tracked->getCreatedAt() ?? new \DateTimeImmutable())->modify(self::HISTORY_WINDOW);
                if (null !== $time && $time < $since) {
                    continue;
                }
                $this->ingestor->ingest(new DetectedTransaction(
                    trackedAddress: $tracked,
                    hash: $hash,
                    status: $tx->status(),
                    amount: $amount,
                    source: TransactionSource::BlockchainPoll,
                    provider: Provider::Blockchain,
                    occurredAt: $time,
                    fromAddress: $tx->fromAddress(),
                    fee: $tx->fee(),
                    payload: $raw,
                ));
                ++$count;
            }
        }

        $this->markChecked($batch);

        return $count;
    }

    /**
     * @return list<list<TrackedAddress>>
     */
    private function batches(Chain $chain, int $maxBatches): array
    {
        $size = BlockchainInfoClient::MULTIADDR_BATCH;
        $limit = $maxBatches * $size;

        // Адреси з транзакціями в очікуванні — завжди, навіть понад ліміт; решта — до ліміту
        $list = [];
        foreach ($this->addresses->findWithPendingTransactions($chain) as $address) {
            $list[$address->getId()] = $address;
        }
        foreach ($this->addresses->findForPolling($chain, $limit + \count($list)) as $address) {
            if (\count($list) >= $limit) {
                break;
            }
            $list[$address->getId()] ??= $address;
        }

        // Невалідні теж позначаємо опитаними, щоб вони не займали чергу
        $invalid = array_filter($list, static fn (TrackedAddress $a): bool => !Btc::isAddress((string) $a->getAddress()));
        $this->markChecked($invalid);

        return array_chunk(array_values(array_diff_key($list, $invalid)), $size);
    }

    /**
     * @param array<TrackedAddress> $addresses
     */
    private function markChecked(array $addresses): void
    {
        if (!$addresses) {
            return;
        }
        $now = new \DateTimeImmutable();
        foreach ($addresses as $address) {
            $address->setTransactionsCheckedAt($now);
        }
        $this->entityManager->flush();
    }
}
