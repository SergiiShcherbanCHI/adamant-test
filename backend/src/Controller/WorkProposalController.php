<?php

namespace App\Controller;

use App\Repository\ChatMessageRepository;
use App\Repository\EstimateRepository;
use App\Repository\WorkProposalRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/estimates/{estimateId}/proposals')]
class WorkProposalController extends AbstractController
{
    public function __construct(
        private readonly EstimateRepository $estimateRepository,
        private readonly WorkProposalRepository $workProposalRepository,
        private readonly ChatMessageRepository $chatMessageRepository,
    ) {
    }

    #[Route('', name: 'api_estimate_proposals_index', methods: ['GET'])]
    public function index(int $estimateId): JsonResponse
    {
        $estimate = $this->estimateRepository->find($estimateId);

        if (!$estimate) {
            return $this->json([
                'success' => false,
                'message' => 'Estimate not found.',
            ], 404);
        }

        $proposals = $this->workProposalRepository
            ->findForEstimate($estimateId);

        $data = [];

        foreach ($proposals as $proposal) {
            $estimateLine = $proposal->getEstimateLine();
            $chatMessage = $proposal->getChatMessage();
            $teamMember = $chatMessage?->getTeamMember();
            $sourceMessages = $this->chatMessageRepository->findByExternalIdsForEstimate(
                $estimateId,
                $proposal->getSourceMessageIds()
            );

            $sourceMessagesData = array_map(
                static function ($message): array {
                    return [
                        'external_id' => $message->getExternalId(),
                        'content' => $message->getContent(),
                        'sender_name' => $message->getTeamMember()?->getName(),
                        'sent_at' => $message->getSentAt()?->format(DATE_ATOM),
                    ];
                },
                $sourceMessages
            );

            $data[] = [
                'id' => $proposal->getId(),
                'work_type' => $proposal->getWorkType(),
                'status' => $proposal->getStatus(),
                'proposed_qty' => $proposal->getProposedQty(),
                'estimate_line' => $estimateLine ? [
                    'id' => $estimateLine->getId(),
                    'description' => $estimateLine->getDescription(),
                    'unit' => $estimateLine->getUnit(),
                ] : null,
                'raw_text' => $proposal->getRawText(),
                'question' => $proposal->getQuestion(),
                'source_message_ids' => $proposal->getSourceMessageIds(),
                'chat_message' => $chatMessage ? [
                    'external_id' => $chatMessage->getExternalId(),
                    'content' => $chatMessage->getContent(),
                    'sender_name' => $teamMember?->getName(),
                    'sent_at' => $chatMessage->getSentAt()?->format(DATE_ATOM),
                ] : null,
                'extraction_run_id' => $proposal->getExtractionRun()?->getId(),
                'source_messages' => $sourceMessagesData,
            ];
        }

        return $this->json([
            'success' => true,
            'data' => $data,
            'total' => count($data),
        ]);
    }
}
