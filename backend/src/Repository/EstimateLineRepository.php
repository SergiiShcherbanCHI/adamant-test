<?php

namespace App\Repository;

use App\Entity\EstimateLine;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EstimateLine>
 */
class EstimateLineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EstimateLine::class);
    }

    /**
     * @return EstimateLine[]
     */
    public function findForEstimate(int $estimateId): array
    {
        return $this->createQueryBuilder('line')
            ->andWhere('IDENTITY(line.estimate) = :estimateId')
            ->setParameter('estimateId', $estimateId)
            ->orderBy('line.position', 'ASC')
            ->addOrderBy('line.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
