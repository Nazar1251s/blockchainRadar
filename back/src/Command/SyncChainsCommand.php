<?php

namespace App\Command;

use App\Entity\Chain;
use App\Enum\Currency;
use App\Repository\ChainRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Створює рядок у chain для кожної валюти з enum, якої ще немає в БД.
 * Мережі, яких немає в enum, не видаляє: на них можуть посилатися адреси.
 */
#[AsCommand('app:chains:sync', 'Створює мережі для всіх валют з App\Enum\Currency')]
final class SyncChainsCommand
{
    public function __construct(
        private readonly ChainRepository $chains,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $existing = array_map(
            static fn (Chain $chain) => $chain->getCurrency(),
            $this->chains->findAll(),
        );

        $added = [];
        foreach (Currency::cases() as $currency) {
            if (in_array($currency, $existing, true)) {
                continue;
            }

            $this->entityManager->persist(new Chain()->setCurrency($currency));
            $added[] = $currency->name;
        }

        if (!$added) {
            $io->success('Усі мережі вже є.');

            return Command::SUCCESS;
        }

        $this->entityManager->flush();
        $io->success('Додано мережі: '.implode(', ', $added).'.');

        return Command::SUCCESS;
    }
}
