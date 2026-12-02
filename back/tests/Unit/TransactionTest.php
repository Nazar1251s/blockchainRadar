<?php

namespace App\Tests\Unit;

use App\Entity\Transaction;
use App\Enum\Provider;
use App\Enum\TransactionStage;
use App\Enum\TransactionStatus;
use PHPUnit\Framework\TestCase;

final class TransactionTest extends TestCase
{
    public function testFirstStatusCheckIsScheduledOnPersist(): void
    {
        $createdAt = new \DateTimeImmutable('2026-01-01 10:00:00');
        $transaction = new Transaction()->setCreatedAt($createdAt);

        $transaction->onPrePersist();

        self::assertEquals(new \DateTimeImmutable('2026-01-01 10:20:00'), $transaction->getNextStatusCheckAt());
        self::assertEquals($createdAt, $transaction->getUpdatedAt());
    }

    public function testStatusUpdatedAtChangesOnlyWithStatus(): void
    {
        $transaction = new Transaction();
        self::assertSame(TransactionStatus::Pending, $transaction->getStatus());

        $transaction->setStatus(TransactionStatus::Pending);
        self::assertNull($transaction->getStatusUpdatedAt());

        $transaction->setStatus(TransactionStatus::Invalid);
        self::assertNotNull($transaction->getStatusUpdatedAt());
    }

    public function testConfirmManuallyStopsStatusChecks(): void
    {
        $transaction = new Transaction()->setNextStatusCheckAt(new \DateTimeImmutable());

        $transaction->confirmManually();

        self::assertSame(TransactionStatus::Confirmed, $transaction->getStatus());
        self::assertTrue($transaction->isManuallyConfirmed());
        self::assertNull($transaction->getNextStatusCheckAt());
        self::assertFalse($transaction->canBeConfirmedManually());

        $this->expectException(\LogicException::class);
        $transaction->confirmManually();
    }

    public function testRateIsOnePerProviderAndStage(): void
    {
        $transaction = new Transaction();

        $pending = $transaction->rate(Provider::Cryptoapis, TransactionStage::Pending);
        $confirmed = $transaction->rate(Provider::Cryptoapis, TransactionStage::Confirmed);

        self::assertSame($pending, $transaction->rate(Provider::Cryptoapis, TransactionStage::Pending));
        self::assertNotSame($pending, $confirmed);
        self::assertSame($transaction, $pending->getTransaction());
        self::assertCount(2, $transaction->getRates());
    }

    public function testMessagesAreAppended(): void
    {
        $transaction = new Transaction()->addMessages(['a'])->addMessages(['b', 'c']);

        self::assertSame(['a', 'b', 'c'], $transaction->getMessageHistory());
    }
}
