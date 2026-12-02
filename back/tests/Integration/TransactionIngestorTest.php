<?php

namespace App\Tests\Integration;

use App\Entity\TrackedAddress;
use App\Enum\Provider;
use App\Enum\TransactionSource;
use App\Enum\TransactionStatus;
use App\Transaction\DetectedTransaction;

/**
 * Запис транзакцій: один рядок на (хеш, адреса), статус не понижується, правило дублів за добу.
 */
final class TransactionIngestorTest extends PipelineTestCase
{
    private TrackedAddress $tracked;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tracked = $this->address('bc1qour');
    }

    public function testCreatesAndConfirmsSameRow(): void
    {
        $created = $this->ingestor()->ingest($this->detected('h1', TransactionStatus::Pending, '0.5'));

        self::assertSame(TransactionStatus::Pending, $created->getStatus());
        self::assertTrue($created->isValid());
        self::assertSame('bc1qour', $created->getAddress());
        self::assertSame(TransactionSource::BlockchainPoll, $created->getSource());
        self::assertNotNull($created->getNextStatusCheckAt());

        $confirmed = $this->ingestor()->ingest($this->detected('h1', TransactionStatus::Confirmed, '0.5', TransactionSource::BlockchainHash));

        self::assertSame($created->getId(), $confirmed->getId());
        self::assertSame(1, $this->transactions()->count([]));
        self::assertSame(TransactionStatus::Confirmed, $confirmed->getStatus());
        self::assertNotNull($confirmed->getConfirmedAt());
        self::assertSame('0.5', $confirmed->getConfirmedAmount());
        self::assertNull($confirmed->getNextStatusCheckAt());
        self::assertCount(2, $confirmed->getMessageHistory());
        // Канал першого виявлення не змінюється
        self::assertSame(TransactionSource::BlockchainPoll, $confirmed->getSource());

        $logs = $this->systemLogs();
        self::assertCount(2, $logs);
        self::assertSame(['success', 'transactions'], [$logs[0]['level'], $logs[0]['channel']]);
        self::assertStringStartsWith('Нова транзакція #'.$created->getId().' h1', $logs[0]['message']);
        self::assertSame('success', $logs[1]['level']);
        self::assertStringContainsString('pending → confirmed', $logs[1]['message']);
    }

    public function testConfirmedIsNotDowngraded(): void
    {
        $this->ingestor()->ingest($this->detected('h1', TransactionStatus::Confirmed, '0.5'));
        $again = $this->ingestor()->ingest($this->detected('h1', TransactionStatus::Pending, '0.5'));

        self::assertSame(TransactionStatus::Confirmed, $again->getStatus());
        self::assertNull($again->getNextStatusCheckAt());
        // Статус не змінився — у лозі лише поява транзакції
        self::assertCount(1, $this->systemLogs());
    }

    public function testDoubleSpendMakesInvalid(): void
    {
        $this->ingestor()->ingest($this->detected('h1', TransactionStatus::Pending, '0.5'));
        $invalid = $this->ingestor()->ingest($this->detected('h1', TransactionStatus::Invalid, '0.5'));

        self::assertSame(TransactionStatus::Invalid, $invalid->getStatus());
        self::assertNull($invalid->getNextStatusCheckAt());

        $last = $this->systemLogs()[1];
        self::assertSame('warning', $last['level']);
        self::assertStringContainsString('pending → invalid', $last['message']);
    }

    public function testSameAmountWithinDayIsInvalid(): void
    {
        $first = $this->ingestor()->ingest($this->detected('h1', TransactionStatus::Pending, '0.5', at: '-3 hours'));
        $second = $this->ingestor()->ingest($this->detected('h2', TransactionStatus::Pending, '0.5', at: '-1 hour'));
        $otherAmount = $this->ingestor()->ingest($this->detected('h3', TransactionStatus::Pending, '0.6', at: '-1 hour'));
        $nextDay = $this->ingestor()->ingest($this->detected('h4', TransactionStatus::Pending, '0.5', at: '+2 days'));

        self::assertTrue($first->isValid());
        self::assertFalse($second->isValid());
        self::assertStringContainsString('#'.$first->getId(), (string) $second->getValidMessage());
        self::assertTrue($otherAmount->isValid());
        self::assertTrue($nextDay->isValid());
    }

    public function testSameHashToAnotherAddressIsSeparateRow(): void
    {
        $other = $this->address('bc1qother');
        $this->ingestor()->ingest($this->detected('h1', TransactionStatus::Pending, '0.5'));
        $this->ingestor()->ingest(new DetectedTransaction($other, 'h1', TransactionStatus::Pending, '0.1', TransactionSource::BlockchainPoll, Provider::Blockchain));

        self::assertSame(2, $this->transactions()->count(['hash' => 'h1']));
    }

    private function detected(
        string $hash,
        TransactionStatus $status,
        string $amount,
        TransactionSource $source = TransactionSource::BlockchainPoll,
        string $at = '-10 minutes',
    ): DetectedTransaction {
        return new DetectedTransaction(
            trackedAddress: $this->tracked,
            hash: $hash,
            status: $status,
            amount: $amount,
            source: $source,
            provider: Provider::Blockchain,
            occurredAt: new \DateTimeImmutable($at),
        );
    }
}
