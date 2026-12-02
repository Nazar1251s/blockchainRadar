<?php

namespace App\Transaction;

use App\Entity\TrackedAddress;
use App\Enum\Currency;
use App\Enum\Provider;
use App\Enum\TransactionSource;
use App\Provider\Blockchain\BlockchainTx;
use App\Repository\ChainRepository;
use App\Repository\TrackedAddressRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Обробка повідомлень ws.blockchain.info (unconfirmed_sub): увесь mempool, тож наші адреси тримаємо в пам'яті
 * і йдемо в БД лише при збігу (у старому коді був запит на кожен вихід кожної транзакції).
 */
class MempoolHandler
{
    public const int REFRESH_SECONDS = 60;

    /** @var array<string, int> адреса → id */
    private array $addresses = [];
    private int $loadedAt = 0;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ChainRepository $chains,
        private readonly TrackedAddressRepository $trackedAddresses,
        private readonly TransactionIngestor $ingestor,
    ) {
    }

    /** Перечитує адреси, якщо минула хвилина (нові адреси підхоплюються без перезапуску) */
    public function refresh(bool $force = false): int
    {
        if ($force || time() - $this->loadedAt >= self::REFRESH_SECONDS) {
            $chain = $this->chains->findActive(Currency::Bitcoin);
            $this->addresses = null === $chain ? [] : $this->trackedAddresses->findAddressMap($chain);
            $this->loadedAt = time();
            $this->entityManager->clear();
        }

        return \count($this->addresses);
    }

    /**
     * @return int скільки надходжень на наші адреси знайдено
     */
    public function handle(string $message): int
    {
        $data = json_decode($message, true);
        if (!\is_array($data) || 'utx' !== ($data['op'] ?? null) || !\is_array($data['x'] ?? null)) {
            return 0;
        }

        $this->refresh();
        $tx = new BlockchainTx($data['x']);
        $hash = $tx->hash();
        $incoming = null === $hash ? [] : $tx->incomingTo($this->addresses);

        foreach ($incoming as $address => $amount) {
            $tracked = $this->entityManager->find(TrackedAddress::class, $this->addresses[$address]);
            if (null === $tracked) {
                continue; // адресу щойно видалили
            }
            $this->ingestor->ingest(new DetectedTransaction(
                trackedAddress: $tracked,
                hash: (string) $hash,
                status: $tx->status(),
                amount: $amount,
                source: TransactionSource::BlockchainSocket,
                provider: Provider::Blockchain,
                occurredAt: $tx->time(),
                fromAddress: $tx->fromAddress(),
                fee: $tx->fee(),
                payload: $data['x'],
            ));
        }
        if ($incoming) {
            $this->entityManager->clear(); // довгоживучий процес: не тримаємо сутності
        }

        return \count($incoming);
    }
}
