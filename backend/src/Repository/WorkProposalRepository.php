<?php

namespace App\Repository;

use App\Entity\WorkProposal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WorkProposal>
 */
class WorkProposalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkProposal::class);
    }

    /**
     * @return WorkProposal[]
     */
    public function findForEstimate(int $estimateId): array
    {
        return $this->createQueryBuilder('proposal')
            ->leftJoin('proposal.estimateLine', 'estimateLine')
            ->addSelect('estimateLine')
            ->leftJoin('proposal.chatMessage', 'chatMessage')
            ->addSelect('chatMessage')
            ->andWhere('IDENTITY(proposal.extractionRun) IN (
                SELECT run.id
                FROM App\Entity\ExtractionRun run
                WHERE IDENTITY(run.estimate) = :estimateId
            )')
            ->setParameter('estimateId', $estimateId)
            ->orderBy('proposal.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
