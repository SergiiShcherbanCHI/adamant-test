<?php

namespace App\Repository;

use App\Entity\ChatMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ChatMessage>
 */
class ChatMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatMessage::class);
    }

    /**
     * @return ChatMessage[]
     */
    public function findForEstimate(int $estimateId): array
    {
        return $this->createQueryBuilder('message')
            ->leftJoin('message.teamMember', 'teamMember')
            ->addSelect('teamMember')
            ->andWhere('IDENTITY(message.estimate) = :estimateId')
            ->setParameter('estimateId', $estimateId)
            ->orderBy('message.sentAt', 'ASC')
            ->addOrderBy('message.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param string[] $externalIds
     *
     * @return ChatMessage[]
     */
    public function findByExternalIdsForEstimate(
        int $estimateId,
        array $externalIds,
    ): array {
        if ([] === $externalIds) {
            return [];
        }

        return $this->createQueryBuilder('message')
            ->leftJoin('message.teamMember', 'teamMember')
            ->addSelect('teamMember')
            ->andWhere('IDENTITY(message.estimate) = :estimateId')
            ->andWhere('message.externalId IN (:externalIds)')
            ->setParameter('estimateId', $estimateId)
            ->setParameter('externalIds', $externalIds)
            ->orderBy('message.sentAt', 'ASC')
            ->addOrderBy('message.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
