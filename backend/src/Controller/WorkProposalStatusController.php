<?php

namespace App\Controller;

use App\Repository\WorkProposalRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WorkProposalStatusController
{
    public function __construct(
        private WorkProposalRepository $proposalRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Route(
        '/api/proposals/{proposalId}/reject',
        name: 'api_proposals_reject',
        methods: ['POST']
    )]
    public function reject(int $proposalId): JsonResponse
    {
        $proposal = $this->proposalRepository->find($proposalId);

        if (!$proposal) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Proposal not found.',
            ], 404);
        }

        if (!in_array($proposal->getStatus(), ['pending', 'needs_info'], true)) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Proposal cannot be rejected in its current status.',
            ], 409);
        }

        $proposal->setStatus('rejected');

        $this->entityManager->flush();

        return new JsonResponse([
            'success' => true,
            'data' => [
                'id' => $proposal->getId(),
                'status' => $proposal->getStatus(),
            ],
        ]);
    }
}
