<?php

namespace App\Command;

use App\Transaction\PriceCollector;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:price:collect', 'Записує поточний курс BTC з blockchain.info/ticker (--cleanup: видаляє курси й логи проксі, старші за тиждень, і системні логи, старші за 30 днів)')]
final class CollectPriceCommand
{
    public function __construct(private readonly PriceCollector $collector)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Лише чистка старих даних')] bool $cleanup = false): int
    {
        if ($cleanup) {
            $deleted = $this->collector->cleanup();
            $io->success("Видалено курсів: {$deleted['prices']}, логів проксі: {$deleted['proxyLogs']}, системних логів: {$deleted['systemLogs']}.");

            return Command::SUCCESS;
        }

        $price = $this->collector->collect();
        $io->writeln("BTC = {$price->getPrice()} USD");

        return Command::SUCCESS;
    }
}
