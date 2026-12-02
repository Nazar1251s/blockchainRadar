<?php

namespace App\Transaction;

use App\Entity\TrackedAddress;
use App\Enum\Provider;
use App\Enum\TransactionSource;
use App\Enum\TransactionStatus;

/**
 * Що побачив один з каналів: надходження на нашу адресу в транзакції $hash.
 */
final readonly class DetectedTransaction
{
    /**
     * @param array<mixed>|null $payload сира відповідь провайдера
     */
    public function __construct(
        public TrackedAddress $trackedAddress,
        public string $hash,
        public TransactionStatus $status,
        /** Сума на нашу адресу в BTC */
        public string $amount,
        public TransactionSource $source,
        public Provider $provider,
        /** Коли транзакція з'явилась у мережі (mempool) */
        public ?\DateTimeImmutable $occurredAt = null,
        /** Коли підтвердилась (час блоку, якщо провайдер його дав) */
        public ?\DateTimeImmutable $confirmedAt = null,
        public ?string $fromAddress = null,
        /** Комісія мережі в BTC */
        public ?string $fee = null,
        public ?array $payload = null,
    ) {
    }
}
