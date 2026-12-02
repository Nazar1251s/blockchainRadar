<?php

namespace App\Transaction;

use App\Enum\LogChannel;
use App\Log\SystemLogger;
use App\Entity\Transaction;
use App\Enum\Provider;
use App\Enum\TransactionSource;
use App\Enum\TransactionStatus;
use App\Provider\Blockchain\BlockchainInfoClient;
use App\Provider\Blockchain\BlockchainTx;
use App\Provider\ProviderException;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Перевірка статусу транзакцій в очікуванні за хешем (BlockchainTransactionHash у старому проєкті).
 * Інтервал росте: 20, 40, 80... хв; через 14 днів перевірки припиняються.
 * На відміну від старого коду підтвердження теж фіксується тут, а не лише double spend.
 */
class StatusChecker
{
    public const int BASE_DELAY_MINUTES = 20;
    public const string GIVE_UP_AFTER = '-14 days';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TransactionRepository $transactions,
        private readonly BlockchainInfoClient $blockchain,
        private readonly TransactionIngestor $ingestor,
        private readonly SystemLogger $logger,
    ) {
    }

    /** Затримка перед наступною перевіркою після $checks перевірок: 20·2^(n-1) хв */
    public static function delayMinutes(int $checks): int
    {
        return self::BASE_DELAY_MINUTES * 2 ** max(0, min($checks, 20) - 1);
    }

    /**
     * @return int скільки транзакцій перевірено
     */
    public function checkDue(int $limit = 50, \DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        $count = 0;
        foreach ($this->transactions->findDueForStatusCheck($now, $limit) as $transaction) {
            try {
                $this->check($transaction, $now);
            } catch (ProviderException $e) {
                // Мережева помилка: спробуємо в наступному запуску, лічильник не чіпаємо
                $this->logger->warning(LogChannel::Providers, "Статус {$transaction->getHash()} не перевірено: {$e->getMessage()}");
                continue;
            }
            ++$count;
        }

        return $count;
    }

    public function check(Transaction $transaction, \DateTimeImmutable $now = new \DateTimeImmutable()): void
    {
        $raw = $this->blockchain->rawtx((string) $transaction->getHash());
        if (null !== $raw) {
            $tx = new BlockchainTx($raw);
            $address = (string) $transaction->getAddress();
            $amount = $tx->incomingTo([$address => true])[$address] ?? $transaction->getAmount();

            $this->ingestor->ingest(new DetectedTransaction(
                trackedAddress: $transaction->getTrackedAddress(),
                hash: (string) $transaction->getHash(),
                status: $tx->status(),
                amount: (string) $amount,
                source: TransactionSource::BlockchainHash,
                provider: Provider::Blockchain,
                occurredAt: $tx->time(),
                fromAddress: $tx->fromAddress(),
                fee: $tx->fee(),
            ));
        }

        if (TransactionStatus::Pending !== $transaction->getStatus()) {
            return; // ingest уже прибрав nextStatusCheckAt
        }

        $transaction->incrementStatusCheckCount();
        if (($transaction->getCreatedAt() ?? $now) < $now->modify(self::GIVE_UP_AFTER)) {
            $transaction->setNextStatusCheckAt(null)->addMessages([[
                'at' => $now->format(\DATE_ATOM),
                'text' => 'Не підтвердилась за 14 днів, перевірку статусу припинено',
                'source' => TransactionSource::BlockchainHash->value,
            ]]);
        } else {
            $transaction->setNextStatusCheckAt($now->modify('+'.self::delayMinutes($transaction->getStatusCheckCount()).' minutes'));
        }
        if (null === $raw) {
            $this->logger->info(LogChannel::Transactions, "blockchain.info не знає транзакцію {$transaction->getHash()}");
        }
        $this->entityManager->flush();
    }
}
