<?php

namespace App\Service;

use App\Entity\Act;
use Doctrine\ORM\EntityManagerInterface;

readonly class ActStatusService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function send(int $actId): Act
    {
        $act = $this->getAct($actId);

        if ('draft' !== $act->getStatus()) {
            throw new \InvalidArgumentException('Only draft acts can be sent.');
        }

        $act
            ->setStatus('sent')
            ->setSentAt(new \DateTimeImmutable());

        $this->entityManager->flush();

        return $act;
    }

    public function approve(int $actId): Act
    {
        $act = $this->getAct($actId);

        if ('sent' !== $act->getStatus()) {
            throw new \InvalidArgumentException('Only sent acts can be approved.');
        }

        $act
            ->setStatus('approved')
            ->setApprovedAt(new \DateTimeImmutable());

        $this->entityManager->flush();

        return $act;
    }

    public function cancel(int $actId): Act
    {
        $act = $this->getAct($actId);

        if (!in_array($act->getStatus(), ['draft', 'sent'], true)) {
            throw new \InvalidArgumentException('Only draft or sent acts can be cancelled.');
        }

        $act
            ->setStatus('cancelled')
            ->setCancelledAt(new \DateTimeImmutable());

        $this->entityManager->flush();

        return $act;
    }

    private function getAct(int $actId): Act
    {
        $act = $this->entityManager
            ->getRepository(Act::class)
            ->find($actId);

        if (!$act) {
            throw new \InvalidArgumentException('Act not found.');
        }

        return $act;
    }
}
