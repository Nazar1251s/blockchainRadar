<?php

namespace App\Repository;

use App\Entity\CryptoapisSubscription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CryptoapisSubscription>
 */
class CryptoapisSubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CryptoapisSubscription::class);
    }

    public function findOldest(): ?CryptoapisSubscription
    {
        return $this->findOneBy([], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * Підписки, адресу яких видалили.
     *
     * @return list<CryptoapisSubscription>
     */
    public function findOrphaned(int $limit): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.trackedAddress IS NULL')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
