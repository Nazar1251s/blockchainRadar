<?php

namespace App\Command;

use App\Transaction\AddressPoller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:transactions:poll', 'Шукає нові транзакції на відстежуваних адресах через blockchain.info/multiaddr')]
final class PollTransactionsCommand
{
    public function __construct(private readonly AddressPoller $poller)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Скільки пачок по 17 адрес опитати за запуск')] int $batches = 5): int
    {
        $result = $this->poller->poll($batches);
        $io->writeln("Адрес: {$result['addresses']}, надходжень: {$result['transactions']}, помилок: {$result['errors']}");

        return $result['errors'] > 0 && 0 === $result['addresses'] ? Command::FAILURE : Command::SUCCESS;
    }
}
