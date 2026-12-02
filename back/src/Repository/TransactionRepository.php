<?php

namespace App\Repository;

use App\Entity\Transaction;
use App\Entity\Chain;
use App\Entity\TrackedAddress;
use App\Enum\TransactionStage;
use App\Enum\TransactionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Transaction>
 */
class TransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transaction::class);
    }

    public function findOneByChainHashAddress(Chain $chain, string $hash, string $address): ?Transaction
    {
        return $this->findOneBy(['chain' => $chain, 'hash' => $hash, 'address' => $address]);
    }

    /**
     * Інша валідна транзакція на ту саму адресу з тією ж сумою, що з'явилась у мережі в межах
     * [$from, $to] (правило дублів зі старого проєкту). Час — occurredAt, без нього — час запису.
     */
    public function findSameAmountBetween(TrackedAddress $address, string $amount, \DateTimeImmutable $from, \DateTimeImmutable $to, ?int $excludeId): ?Transaction
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.trackedAddress = :address')
            ->andWhere('t.valid = true')
            ->andWhere('COALESCE(t.occurredAt, t.createdAt) BETWEEN :from AND :to')
            ->andWhere('COALESCE(t.amount, t.confirmedAmount) = :amount')
            ->setParameter('address', $address)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setParameter('amount', $amount)
            ->orderBy('t.id', 'ASC')
            ->setMaxResults(1);
        if (null !== $excludeId) {
            $qb->andWhere('t.id <> :id')->setParameter('id', $excludeId);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Валідні транзакції в очікуванні, яким настав час перевірки статусу.
     *
     * @return list<Transaction>
     */
    public function findDueForStatusCheck(\DateTimeImmutable $now, int $limit): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.status = :pending')
            ->andWhere('t.valid = true')
            ->andWhere('t.nextStatusCheckAt IS NOT NULL')
            ->andWhere('t.nextStatusCheckAt <= :now')
            ->setParameter('pending', TransactionStatus::Pending)
            ->setParameter('now', $now)
            ->orderBy('t.nextStatusCheckAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Транзакції, для яких ще не підтягнули курси етапу.
     *
     * @return list<Transaction>
     */
    public function findToEnrich(TransactionStage $stage, int $limit): array
    {
        $qb = $this->createQueryBuilder('t')->orderBy('t.id', 'ASC')->setMaxResults($limit);
        if (TransactionStage::Pending === $stage) {
            $qb->andWhere('t.pendingEnrichedAt IS NULL')->andWhere('t.amount IS NOT NULL');
        } else {
            $qb->andWhere('t.confirmedEnrichedAt IS NULL')->andWhere('t.status = :confirmed')
                ->setParameter('confirmed', TransactionStatus::Confirmed);
        }

        return $qb->getQuery()->getResult();
    }
}
