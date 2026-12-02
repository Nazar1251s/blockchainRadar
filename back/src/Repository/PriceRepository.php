<?php

namespace App\Repository;

use App\Entity\Price;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Price>
 */
class PriceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Price::class);
    }

    /**
     * Найближчий до моменту курс у вікні ±$minutes хв.
     */
    public function findNearest(string $symbol, \DateTimeImmutable $at, int $minutes): ?Price
    {
        $prices = $this->createQueryBuilder('p')
            ->andWhere('p.symbol = :symbol')
            ->andWhere('p.at BETWEEN :from AND :to')
            ->setParameter('symbol', $symbol)
            ->setParameter('from', $at->modify("-{$minutes} minutes"))
            ->setParameter('to', $at->modify("+{$minutes} minutes"))
            ->getQuery()
            ->getResult();

        $nearest = null;
        foreach ($prices as $price) {
            if (null === $nearest || abs($price->getAt()->getTimestamp() - $at->getTimestamp()) < abs($nearest->getAt()->getTimestamp() - $at->getTimestamp())) {
                $nearest = $price;
            }
        }

        return $nearest;
    }

    public function deleteOlderThan(\DateTimeImmutable $before): int
    {
        return $this->createQueryBuilder('p')->delete()->where('p.at < :before')
            ->setParameter('before', $before)->getQuery()->execute();
    }
}
