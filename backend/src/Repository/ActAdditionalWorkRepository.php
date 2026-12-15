<?php

namespace App\Repository;

use App\Entity\ActAdditionalWork;
use App\Entity\WorkConfirmation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ActAdditionalWork>
 */
class ActAdditionalWorkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ActAdditionalWork::class);
    }

    /**
     * @return WorkConfirmation[]
     */
    /**
     * @return WorkConfirmation[]
     */
    public function findAvailableForEstimate(int $estimateId): array
    {
        return $this->getEntityManager()
            ->createQueryBuilder()
            ->select('wc')
            ->from(WorkConfirmation::class, 'wc')
            ->innerJoin('wc.proposal', 'wp')
            ->innerJoin('wp.extractionRun', 'er')
            ->where('er.estimate = :estimateId')
            ->andWhere('wp.workType = :workType')
            ->andWhere('wp.status = :confirmedStatus')
            ->andWhere('NOT EXISTS (
            SELECT aw2.id
            FROM App\Entity\ActAdditionalWork aw2
            INNER JOIN aw2.act a2
            WHERE aw2.workConfirmation = wc
            AND a2.status != :cancelledStatus
        )')
            ->setParameter('estimateId', $estimateId)
            ->setParameter('workType', 'additional')
            ->setParameter('confirmedStatus', 'confirmed')
            ->setParameter('cancelledStatus', 'cancelled')
            ->orderBy('wc.confirmedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
