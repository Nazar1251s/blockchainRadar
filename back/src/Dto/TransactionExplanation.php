<?php

namespace App\Dto;

/**
 * Відповідь POST /api/transactions/{id}/explain.
 */
final readonly class TransactionExplanation
{
    public function __construct(
        public string $text,
        public \DateTimeImmutable $generatedAt,
    ) {
    }
}
