<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\WhiteList;
use App\Enum\WhiteListType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WhiteList>
 */
class WhiteListRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WhiteList::class);
    }

    /**
     * Записи, що стосуються користувача і типу доступу:
     * без користувачів (діють на всіх) або з цим користувачем; тип порожній або збігається.
     *
     * @return list<WhiteList>
     */
    public function findApplicable(User $user, WhiteListType $type): array
    {
        return $this->createQueryBuilder('w')
            ->andWhere('w.type IS NULL OR w.type = :type')
            ->andWhere('w.users IS EMPTY OR :user MEMBER OF w.users')
            ->setParameter('type', $type)
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }
}
