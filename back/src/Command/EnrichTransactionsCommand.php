<?php

namespace App\Command;

use App\Transaction\TransactionEnricher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:transactions:enrich', 'Підтягує курси, комісію й відправника для нових і підтверджених транзакцій')]
final class EnrichTransactionsCommand
{
    public function __construct(private readonly TransactionEnricher $enricher)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Скільки транзакцій кожного етапу за запуск')] int $limit = 20): int
    {
        $io->writeln('Оброблено: '.$this->enricher->enrichPending($limit));

        return Command::SUCCESS;
    }
}
