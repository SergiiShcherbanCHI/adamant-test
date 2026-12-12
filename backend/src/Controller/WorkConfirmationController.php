<?php

namespace App\Controller;

use App\Entity\WorkConfirmation;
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

		if ($proposal->getStatus() === 'confirmed') {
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

		if (!$estimateLine || $proposal->getWorkType() !== 'estimate') {
			return $this->json([
				'success' => false,
				'message' => 'Only estimate proposals can be confirmed.',
			], 422);
		}

		try {
			$payload = $request->toArray();
		} catch (\JsonException) {
			return $this->json([
				'success' => false,
				'message' => 'Invalid JSON payload.',
			], 400);
		}

		$qty = $payload['qty'] ?? $proposal->getProposedQty();

		if (
			!is_string($qty) && !is_int($qty) && !is_float($qty)
			|| !is_numeric((string) $qty)
			|| (float) $qty <= 0
		) {
			return $this->json([
				'success' => false,
				'message' => 'Quantity must be a positive number.',
			], 422);
		}

		$confirmation = new WorkConfirmation();
		$confirmation
			->setProposal($proposal)
			->setEstimateLine($estimateLine)
			->setQty(number_format((float) $qty, 3, '.', ''))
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
}