<?php

namespace App\Repository;

use App\Entity\Act;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Act>
 */
class ActRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Act::class);
    }

    /**
     * @return Act[]
     */
    public function findForEstimate(int $estimateId): array
    {
        return $this->createQueryBuilder('act')
            ->leftJoin('act.lines', 'line')
            ->addSelect('line')
            ->andWhere('IDENTITY(act.estimate) = :estimateId')
            ->setParameter('estimateId', $estimateId)
            ->orderBy('act.number', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findWithLines(int $id): ?Act
    {
        return $this->createQueryBuilder('act')
            ->leftJoin('act.lines', 'line')
            ->addSelect('line')
            ->andWhere('act.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
