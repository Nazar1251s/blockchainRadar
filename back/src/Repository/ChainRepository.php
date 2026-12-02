<?php

namespace App\Repository;

use App\Entity\Chain;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Chain>
 */
class ChainRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Chain::class);
    }

    /** Активна мережа валюти або null (мережу вимкнули в адмінці) */
    public function findActive(\App\Enum\Currency $currency): ?Chain
    {
        return $this->findOneBy(['currency' => $currency, 'active' => true]);
    }
}
