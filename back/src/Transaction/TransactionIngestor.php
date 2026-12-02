<?php

namespace App\Transaction;

use App\Enum\LogChannel;
use App\Log\SystemLogger;
use App\Entity\Transaction;
use App\Enum\TransactionStatus;
use App\Repository\TransactionRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

/**
 * Єдина точка запису транзакцій з усіх каналів (опитування, websocket, перевірка хешу, вебхук).
 *
 * Новий (мережа, хеш, адреса) — створює транзакцію й перевіряє правило дублів.
 * Наявний — оновлює статус, не понижуючи його (підтверджена лишається підтвердженою).
 * На відміну від старого проєкту підтвердження не створює другий рядок.
 */
class TransactionIngestor
{
    /** Правило дублів зі старого TransactionService::valid: та сама сума на ту саму адресу в межах доби */
    public const string DUPLICATE_WINDOW = '1 day';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ManagerRegistry $registry,
        private readonly TransactionRepository $transactions,
        private readonly LoggerInterface $logger,
        private readonly SystemLogger $systemLog,
    ) {
    }

    public function ingest(DetectedTransaction $detected): Transaction
    {
        $chain = $detected->trackedAddress->getChain();
        $address = (string) $detected->trackedAddress->getAddress();

        $existing = $this->transactions->findOneByChainHashAddress($chain, $detected->hash, $address);
        if (null !== $existing) {
            $this->updateAndLog($existing, $detected);

            return $existing;
        }

        $transaction = $this->create($detected);
        try {
            $this->entityManager->persist($transaction);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Інший канал (websocket чи опитування) щойно записав ту саму транзакцію.
            // EntityManager після помилки закритий: відкриваємо новий і оновлюємо записаний рядок
            $this->registry->resetManager();
            $this->logger->info("Транзакцію {$detected->hash} вже записав інший процес, оновлюю");
            $existing = $this->transactions->findOneByChainHashAddress($chain, $detected->hash, $address)
                ?? throw $e;
            $this->updateAndLog($existing, $detected);

            return $existing;
        }

        $this->systemLog->success(LogChannel::Transactions, \sprintf('Нова транзакція #%d %s → %s: %s BTC (%s)', $transaction->getId(), $detected->hash, $address, $detected->amount, $detected->status->value), [
            'source' => $detected->source->value,
        ]);

        return $transaction;
    }

    private function create(DetectedTransaction $d): Transaction
    {
        $transaction = new Transaction()
            ->setTrackedAddress($d->trackedAddress)
            ->setHash($d->hash)
            ->setSource($d->source)
            ->setProvider($d->provider)
            ->setProviderPayload($d->payload)
            ->setFromAddress($d->fromAddress)
            ->setOccurredAt($d->occurredAt ?? $d->confirmedAt)
            ->setAmount($d->amount)
            ->setFee($d->fee)
            ->setStatus($d->status)
            ->addMessages([$this->message("Виявлено: {$this->statusTitle($d->status)}", $d)]);

        if (TransactionStatus::Confirmed === $d->status) {
            $this->fillConfirmed($transaction, $d);
        }

        // Вікно в обидва боки: канали можуть побачити транзакції не в хронологічному порядку
        $at = $transaction->getOccurredAt() ?? new \DateTimeImmutable();
        $duplicate = $this->transactions->findSameAmountBetween(
            $d->trackedAddress,
            $d->amount,
            $at->modify('-'.self::DUPLICATE_WINDOW),
            $at->modify('+'.self::DUPLICATE_WINDOW),
            null,
        );
        if (null !== $duplicate) {
            $transaction->setValid(false)->setValidMessage(\sprintf(
                'У межах доби на цю адресу вже приходила транзакція #%d з такою ж сумою %s BTC',
                $duplicate->getId(),
                $d->amount,
            ));
        } else {
            $transaction->setValid(true);
        }

        return $transaction;
    }

    private function updateAndLog(Transaction $transaction, DetectedTransaction $d): void
    {
        $before = $transaction->getStatus();
        $this->update($transaction, $d);
        $this->entityManager->flush();

        $after = $transaction->getStatus();
        if ($after === $before) {
            return;
        }
        $message = \sprintf('Транзакція #%d %s: %s → %s', $transaction->getId(), $transaction->getHash(), $before->value, $after->value);
        $context = ['source' => $d->source->value];
        TransactionStatus::Invalid === $after
            ? $this->systemLog->warning(LogChannel::Transactions, $message, $context)
            : $this->systemLog->success(LogChannel::Transactions, $message, $context);
    }

    private function update(Transaction $transaction, DetectedTransaction $d): void
    {
        // Те, чого могло не бути при першому виявленні
        if (null === $transaction->getFromAddress() && null !== $d->fromAddress) {
            $transaction->setFromAddress($d->fromAddress);
        }
        if (null === $transaction->getFee() && null !== $d->fee) {
            $transaction->setFee($d->fee);
        }
        if (null === $transaction->getOccurredAt() && null !== $d->occurredAt) {
            $transaction->setOccurredAt($d->occurredAt);
        }

        $current = $transaction->getStatus();
        if ($current === $d->status) {
            // Підтверджена вручну, а тепер і в блокчейні: доповнюємо дані підтвердження
            if (TransactionStatus::Confirmed === $current && null === $transaction->getConfirmedAt()) {
                $this->fillConfirmed($transaction, $d);
                $transaction->addMessages([$this->message('Підтверджено в блокчейні', $d)]);
            }

            return;
        }

        if (TransactionStatus::Confirmed === $current) {
            return; // не понижуємо
        }

        if (TransactionStatus::Confirmed === $d->status) {
            $this->fillConfirmed($transaction, $d);
            $transaction->setStatus(TransactionStatus::Confirmed)
                ->addMessages([$this->message('Підтверджено', $d)]);

            return;
        }

        if (TransactionStatus::Invalid === $d->status) {
            $transaction->setStatus(TransactionStatus::Invalid)
                ->setNextStatusCheckAt(null)
                ->addMessages([$this->message('Невалідна: подвійна витрата (double spend)', $d)]);
        }
        // invalid → pending не робимо: подвійну витрату не скасовуємо
    }

    private function fillConfirmed(Transaction $transaction, DetectedTransaction $d): void
    {
        $transaction
            ->setConfirmedAt($d->confirmedAt ?? new \DateTimeImmutable())
            ->setConfirmedAmount($d->amount)
            ->setConfirmedFee($transaction->getConfirmedFee() ?? $d->fee ?? $transaction->getFee())
            ->setNextStatusCheckAt(null);
    }

    /**
     * @return array{at: string, text: string, source: string}
     */
    private function message(string $text, DetectedTransaction $d): array
    {
        return ['at' => new \DateTimeImmutable()->format(\DATE_ATOM), 'text' => $text, 'source' => $d->source->value];
    }

    private function statusTitle(TransactionStatus $status): string
    {
        return match ($status) {
            TransactionStatus::Pending => 'очікує підтвердження',
            TransactionStatus::Confirmed => 'підтверджена',
            TransactionStatus::Invalid => 'невалідна',
        };
    }
}
