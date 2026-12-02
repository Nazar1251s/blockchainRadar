<?php

namespace App\Repository;

use App\Entity\Proxy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Proxy>
 */
class ProxyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Proxy::class);
    }

    /**
     * Активний проксі, яким найдавніше користувались (як getProxyForRequest у старому проєкті).
     *
     * @param list<int> $excludeIds уже спробувані в цьому запиті
     */
    public function findNextForRequest(array $excludeIds): ?Proxy
    {
        $qb = $this->createQueryBuilder('p')
            ->andWhere('p.active = true')
            ->addSelect('CASE WHEN p.lastRequestAt IS NULL THEN 0 ELSE 1 END AS HIDDEN used')
            ->addOrderBy('used', 'ASC')
            ->addOrderBy('p.lastRequestAt', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setMaxResults(1);
        if ($excludeIds) {
            $qb->andWhere('p.id NOT IN (:ids)')->setParameter('ids', $excludeIds);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }
}
