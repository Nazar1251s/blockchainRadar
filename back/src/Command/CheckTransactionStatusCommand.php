<?php

namespace App\Command;

use App\Transaction\StatusChecker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:transactions:check-status', 'Перевіряє за хешем статус транзакцій в очікуванні (blockchain.info/rawtx)')]
final class CheckTransactionStatusCommand
{
    public function __construct(private readonly StatusChecker $checker)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Скільки транзакцій за запуск')] int $limit = 50): int
    {
        $io->writeln('Перевірено: '.$this->checker->checkDue($limit));

        return Command::SUCCESS;
    }
}
