<?php

namespace App\Controller;

use App\Entity\WorkConfirmation;
use App\Repository\EstimateLineRepository;
use App\Repository\WorkProposalRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

class WorkConfirmationController extends AbstractController
{
    public function __construct(
        private readonly WorkProposalRepository $workProposalRepository,
        private readonly EstimateLineRepository $estimateLineRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route(
        '/api/proposals/{proposalId}/confirm',
        name: 'api_proposal_confirm',
        methods: ['POST']
    )]
    public function confirm(int $proposalId, Request $request): JsonResponse
    {
        $proposal = $this->workProposalRepository->find($proposalId);

        if (!$proposal) {
            return $this->json([
                'success' => false,
                'message' => 'Proposal not found.',
            ], 404);
        }

        if ('confirmed' === $proposal->getStatus()) {
            return $this->json([
                'success' => false,
                'message' => 'Proposal is already confirmed.',
            ], 409);
        }

        if (!in_array($proposal->getStatus(), ['pending', 'needs_info'], true)) {
            return $this->json([
                'success' => false,
                'message' => 'Proposal cannot be confirmed.',
            ], 422);
        }

        $estimateLine = $proposal->getEstimateLine();

        if (!$estimateLine || 'estimate' !== $proposal->getWorkType()) {
            return $this->json([
                'success' => false,
                'message' => 'Only estimate proposals can be confirmed.',
            ], 422);
        }

        $payload = $request->toArray();

        $qty = $payload['qty'] ?? $proposal->getProposedQty();

        if (!is_string($qty) && !is_int($qty)) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be a positive number.',
            ], 422);
        }

        $qty = (string) $qty;

        if (!preg_match('/^\d+(\.\d{1,3})?$/', $qty)) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be a positive number with up to 3 decimal places.',
            ], 422);
        }

        [$integer, $decimal] = array_pad(
            explode('.', $qty, 2),
            2,
            ''
        );

        $qtyMilli = ((int) $integer * 1000)
            + (int) str_pad($decimal, 3, '0');

        if ($qtyMilli <= 0) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be greater than zero.',
            ], 422);
        }

        $qty = intdiv($qtyMilli, 1000)
            .'.'
            .str_pad((string) ($qtyMilli % 1000), 3, '0', STR_PAD_LEFT);

        $confirmation = new WorkConfirmation();
        $confirmation
            ->setProposal($proposal)
            ->setEstimateLine($estimateLine)
            ->setDescription($estimateLine->getDescription())
            ->setUnit($estimateLine->getUnit())
            ->setQty($qty)
            ->setConfirmedAt(new \DateTimeImmutable());

        $proposal->setStatus('confirmed');

        $this->entityManager->persist($confirmation);
        $this->entityManager->flush();

        return $this->json([
            'success' => true,
            'data' => [
                'proposal_id' => $proposal->getId(),
                'confirmation_id' => $confirmation->getId(),
                'qty' => $confirmation->getQty(),
                'status' => $proposal->getStatus(),
                'confirmed_at' => $confirmation->getConfirmedAt()?->format(DATE_ATOM),
            ],
        ], 201);
    }

    #[Route(
        '/api/proposals/{proposalId}/confirm-additional',
        name: 'api_proposal_confirm_additional',
        methods: ['POST']
    )]
    public function confirmAdditional(int $proposalId, Request $request): JsonResponse
    {
        $proposal = $this->workProposalRepository->find($proposalId);

        if (!$proposal) {
            return $this->json([
                'success' => false,
                'message' => 'Proposal not found.',
            ], 404);
        }

        if (
            'pending' !== $proposal->getStatus()
            || 'additional' !== $proposal->getWorkType()
        ) {
            return $this->json([
                'success' => false,
                'message' => 'Only pending additional proposals can be confirmed.',
            ], 409);
        }

        $payload = $request->toArray();

        $description = $payload['description'] ?? null;
        $unit = $payload['unit'] ?? null;
        $qty = $payload['qty'] ?? null;

        if (!is_string($description) || '' === trim($description) || mb_strlen(trim($description)) > 255) {
            return $this->json([
                'success' => false,
                'message' => 'Description is required and must not exceed 255 characters.',
            ], 422);
        }

        if (!is_string($unit) || '' === trim($unit) || mb_strlen(trim($unit)) > 32) {
            return $this->json([
                'success' => false,
                'message' => 'Unit is required and must not exceed 32 characters.',
            ], 422);
        }

        if (!is_string($qty) && !is_int($qty)) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be a positive number.',
            ], 422);
        }

        $qty = (string) $qty;

        if (!preg_match('/^\d{1,9}(\.\d{1,3})?$/', $qty)) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be a positive number with up to 3 decimal places.',
            ], 422);
        }

        [$integer, $decimal] = array_pad(explode('.', $qty, 2), 2, '');

        $qtyMilli = ((int) $integer * 1000)
            + (int) str_pad($decimal, 3, '0');

        if ($qtyMilli <= 0) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be greater than zero.',
            ], 422);
        }

        $qty = intdiv($qtyMilli, 1000)
            .'.'
            .str_pad((string) ($qtyMilli % 1000), 3, '0', STR_PAD_LEFT);

        $confirmation = new WorkConfirmation();
        $confirmation
            ->setProposal($proposal)
            ->setEstimateLine(null)
            ->setDescription(trim($description))
            ->setUnit(trim($unit))
            ->setQty($qty)
            ->setConfirmedAt(new \DateTimeImmutable());

        $proposal->setStatus('confirmed');

        $this->entityManager->persist($confirmation);
        $this->entityManager->flush();

        return $this->json([
            'success' => true,
            'data' => [
                'proposal_id' => $proposal->getId(),
                'confirmation_id' => $confirmation->getId(),
                'description' => $confirmation->getDescription(),
                'unit' => $confirmation->getUnit(),
                'qty' => $confirmation->getQty(),
                'status' => $proposal->getStatus(),
                'confirmed_at' => $confirmation->getConfirmedAt()?->format(DATE_ATOM),
            ],
        ], 201);
    }

    #[Route(
        '/api/proposals/{proposalId}/resolve',
        name: 'api_proposal_resolve',
        methods: ['POST']
    )]
    public function resolve(int $proposalId, Request $request): JsonResponse
    {
        $proposal = $this->workProposalRepository->find($proposalId);

        if (!$proposal) {
            return $this->json([
                'success' => false,
                'message' => 'Proposal not found.',
            ], 404);
        }

        if (
            'needs_info' !== $proposal->getStatus()
            || 'unclassified' !== $proposal->getWorkType()
        ) {
            return $this->json([
                'success' => false,
                'message' => 'Only unclassified proposals requiring information can be resolved.',
            ], 409);
        }

        $payload = $request->toArray();

        $estimateLineId = $payload['estimate_line_id'] ?? null;
        $qty = $payload['qty'] ?? null;

        if (!is_int($estimateLineId) || $estimateLineId <= 0) {
            return $this->json([
                'success' => false,
                'message' => 'A valid estimate line ID is required.',
            ], 422);
        }

        $estimateLine = $this->estimateLineRepository->find($estimateLineId);

        if (!$estimateLine) {
            return $this->json([
                'success' => false,
                'message' => 'Estimate line not found.',
            ], 404);
        }

        $estimate = $proposal->getExtractionRun()?->getEstimate();

        if (
            !$estimate
            || $estimateLine->getEstimate()?->getId() !== $estimate->getId()
        ) {
            return $this->json([
                'success' => false,
                'message' => 'Estimate line does not belong to this proposal project.',
            ], 422);
        }

        if (!is_string($qty) && !is_int($qty)) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be a positive number.',
            ], 422);
        }

        $qty = (string) $qty;

        if (!preg_match('/^\d{1,9}(\.\d{1,3})?$/', $qty)) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be a positive number with up to 3 decimal places.',
            ], 422);
        }

        [$integer, $decimal] = array_pad(
            explode('.', $qty, 2),
            2,
            ''
        );

        $qtyMilli = ((int) $integer * 1000)
            + (int) str_pad($decimal, 3, '0');

        if ($qtyMilli <= 0) {
            return $this->json([
                'success' => false,
                'message' => 'Quantity must be greater than zero.',
            ], 422);
        }

        $qty = intdiv($qtyMilli, 1000)
            .'.'
            .str_pad((string) ($qtyMilli % 1000), 3, '0', STR_PAD_LEFT);

        $proposal
            ->setEstimateLine($estimateLine)
            ->setWorkType('estimate')
            ->setProposedQty($qty)
            ->setStatus('pending')
            ->setQuestion(null);

        $this->entityManager->flush();

        return $this->json([
            'success' => true,
            'data' => [
                'id' => $proposal->getId(),
                'work_type' => $proposal->getWorkType(),
                'status' => $proposal->getStatus(),
                'estimate_line_id' => $estimateLine->getId(),
                'qty' => $proposal->getProposedQty(),
            ],
        ]);
    }
}
