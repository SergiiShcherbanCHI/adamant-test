<?php

namespace App\Controller;

use App\Entity\EstimateLine;
use App\Service\WorkAvailabilityService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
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

    #[Route(
        '/api/estimate-lines/{lineId}/price',
        name: 'api_estimate_line_update_price',
        methods: ['PATCH']
    )]
    public function updatePrice(
        int $lineId,
        Request $request,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $line = $entityManager
            ->getRepository(EstimateLine::class)
            ->find($lineId);

        if (!$line) {
            return $this->json([
                'success' => false,
                'message' => 'Estimate line not found.',
            ], 404);
        }

        try {
            $data = $request->toArray();
        } catch (\Throwable) {
            return $this->json([
                'success' => false,
                'message' => 'Invalid JSON.',
            ], 400);
        }

        $price = $data['unit_price'] ?? null;

        if (
            !is_string($price)
            || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $price)
            || (float) $price <= 0
        ) {
            return $this->json([
                'success' => false,
                'message' => 'Price must be a positive amount with up to 2 decimal places.',
            ], 422);
        }

        $price = number_format((float) $price, 2, '.', '');

        $line->setUnitPrice($price);
        $entityManager->flush();

        return $this->json([
            'success' => true,
            'data' => [
                'estimate_line_id' => $line->getId(),
                'unit_price' => $line->getUnitPrice(),
            ],
        ]);
    }
}
