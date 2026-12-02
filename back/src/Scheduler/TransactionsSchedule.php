<?php

namespace App\Scheduler;

use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Розклад пошуку транзакцій. Виконує сервіс worker:
 *   php bin/console messenger:consume scheduler_transactions
 * Задачі йдуть по черзі в одному процесі, тож одна й та сама не запускається двічі одночасно.
 */
#[AsSchedule('transactions')]
final class TransactionsSchedule implements ScheduleProviderInterface
{
    public function __construct(private readonly CacheInterface $cache)
    {
    }

    public function getSchedule(): Schedule
    {
        return new Schedule()
            ->add(
                RecurringMessage::every('20 seconds', new RunCommandMessage('app:price:collect')),
                RecurringMessage::every('30 seconds', new RunCommandMessage('app:transactions:enrich')),
                RecurringMessage::every('2 minutes', new RunCommandMessage('app:transactions:poll')),
                RecurringMessage::every('5 minutes', new RunCommandMessage('app:transactions:check-status')),
                RecurringMessage::every('10 minutes', new RunCommandMessage('app:cryptoapis:sync')),
                RecurringMessage::every('1 day', new RunCommandMessage('app:price:collect --cleanup'), from: new \DateTimeImmutable('03:17')),
            )
            // Після перезапуску не наздоганяти всі пропущені запуски, лише останній
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true);
    }
}
