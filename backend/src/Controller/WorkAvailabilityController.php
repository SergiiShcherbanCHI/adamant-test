<?php

namespace App\Controller;

use App\Service\WorkAvailabilityService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class WorkAvailabilityController extends AbstractController
{
	public function __construct(
		private readonly WorkAvailabilityService $availabilityService,
	) {
	}

	#[Route(
		'/api/estimates/{estimateId}/availability',
		name: 'api_estimate_availability',
		methods: ['GET']
	)]
	public function index(int $estimateId): JsonResponse
	{
		try {
			$data = $this->availabilityService
				->getForEstimate($estimateId);
		} catch (\InvalidArgumentException) {
			return $this->json([
				'success' => false,
				'message' => 'Estimate not found.',
			], 404);
		}

		return $this->json([
			'success' => true,
			'data' => $data,
			'total' => count($data),
		]);
	}
}