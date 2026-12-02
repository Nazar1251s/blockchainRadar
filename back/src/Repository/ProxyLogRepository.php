<?php

namespace App\Repository;

use App\Entity\ProxyLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProxyLog>
 */
class ProxyLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProxyLog::class);
    }

    public function deleteOlderThan(\DateTimeImmutable $before): int
    {
        return $this->createQueryBuilder('l')->delete()->where('l.requestedAt < :before')
            ->setParameter('before', $before)->getQuery()->execute();
    }
}
