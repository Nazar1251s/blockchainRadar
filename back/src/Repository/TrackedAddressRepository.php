<?php

namespace App\Repository;

use App\Entity\TrackedAddress;
use App\Entity\Chain;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TrackedAddress>
 */
class TrackedAddressRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TrackedAddress::class);
    }

    /**
     * Черга опитування: адреси активної мережі, яких ще не опитували або опитували найдавніше.
     *
     * @return list<TrackedAddress>
     */
    public function findForPolling(Chain $chain, int $limit): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.chain = :chain')
            ->setParameter('chain', $chain)
            // DQL не знає NULLS FIRST: ще не опитані адреси — першими
            ->addSelect('CASE WHEN a.transactionsCheckedAt IS NULL THEN 0 ELSE 1 END AS HIDDEN checked')
            ->addOrderBy('checked', 'ASC')
            ->addOrderBy('a.transactionsCheckedAt', 'ASC')
            ->addOrderBy('a.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Адреси, на які є транзакції в очікуванні: їх опитуємо щоразу, поза чергою.
     *
     * @return list<TrackedAddress>
     */
    public function findWithPendingTransactions(Chain $chain): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.chain = :chain')
            ->andWhere('EXISTS (SELECT 1 FROM App\Entity\Transaction t WHERE t.trackedAddress = a AND t.status = :pending AND t.valid = true)')
            ->setParameter('chain', $chain)
            ->setParameter('pending', \App\Enum\TransactionStatus::Pending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Мапа адреса → id для мережі (для websocket: перевірка кожного виходу mempool без запиту в БД).
     *
     * @return array<string, int>
     */
    public function findAddressMap(Chain $chain): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('a.id', 'a.address')
            ->andWhere('a.chain = :chain')
            ->setParameter('chain', $chain)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'id', 'address');
    }

    /**
     * Адреси активної мережі, для яких бракує хоча б однієї з підписок Crypto APIs.
     *
     * @param list<string> $eventTypes
     *
     * @return list<TrackedAddress>
     */
    public function findWithoutCryptoapisSubscriptions(Chain $chain, array $eventTypes, int $limit): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.chain = :chain')
            ->andWhere('(SELECT COUNT(s.id) FROM App\Entity\CryptoapisSubscription s WHERE s.trackedAddress = a AND s.eventType IN (:events)) < :count')
            ->setParameter('chain', $chain)
            ->setParameter('events', $eventTypes)
            ->setParameter('count', \count($eventTypes))
            ->orderBy('a.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
