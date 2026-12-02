<?php

namespace App\Command;

use App\Transaction\Cryptoapis\SubscriptionSync;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:cryptoapis:sync', 'Створює підписки Crypto APIs для нових адрес і прибирає підписки видалених')]
final class SyncCryptoapisSubscriptionsCommand
{
    public function __construct(private readonly SubscriptionSync $sync)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Скільки адрес за запуск')] int $limit = 50): int
    {
        $result = $this->sync->sync($limit);
        $io->writeln("Створено: {$result['created']}, видалено: {$result['removed']}, помилок: {$result['errors']}");

        return Command::SUCCESS;
    }
}
