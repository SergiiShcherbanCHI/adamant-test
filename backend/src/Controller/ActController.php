<?php

namespace App\Controller;

use App\Entity\Estimate;
use App\Repository\ActAdditionalWorkRepository;
use App\Repository\ActRepository;
use App\Service\ActService;
use App\Service\ActStatusService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

class ActController extends AbstractController
{
    #[Route(
        '/api/estimates/{estimateId}/acts',
        name: 'api_estimate_acts_index',
        methods: ['GET']
    )]
    public function index(
        int $estimateId,
        ActRepository $actRepository,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $estimate = $entityManager
            ->getRepository(Estimate::class)
            ->find($estimateId);

        if (!$estimate) {
            return $this->json([
                'success' => false,
                'message' => 'Estimate not found.',
            ], 404);
        }

        $acts = $actRepository->findForEstimate($estimateId);

        $data = [];

        foreach ($acts as $act) {
            $lines = [];

            foreach ($act->getLines() as $line) {
                $lines[] = [
                    'id' => $line->getId(),
                    'estimate_line_id' => $line->getEstimateLine()->getId(),
                    'description' => $line->getDescription(),
                    'unit' => $line->getUnit(),
                    'qty' => $line->getQty(),
                    'unit_price' => $line->getUnitPrice(),
                    'line_total' => $line->getLineTotal(),
                ];
            }

            $additionalWorks = [];

            foreach ($act->getAdditionalWorks() as $work) {
                $additionalWorks[] = [
                    'id' => $work->getId(),
                    'work_confirmation_id' => $work->getWorkConfirmation()->getId(),
                    'description' => $work->getDescription(),
                    'unit' => $work->getUnit(),
                    'qty' => $work->getQty(),
                    'unit_price' => $work->getUnitPrice(),
                    'line_total' => $work->getLineTotal(),
                ];
            }

            $data[] = [
                'id' => $act->getId(),
                'number' => $act->getNumber(),
                'status' => $act->getStatus(),
                'period_from' => $act->getPeriodFrom()->format('Y-m-d'),
                'period_to' => $act->getPeriodTo()->format('Y-m-d'),
                'subtotal' => $act->getSubtotal(),
                'vat_rate' => $act->getVatRate(),
                'vat_amount' => $act->getVatAmount(),
                'total' => $act->getTotal(),
                'created_at' => $act->getCreatedAt()?->format(DATE_ATOM),
                'sent_at' => $act->getSentAt()?->format(DATE_ATOM),
                'approved_at' => $act->getApprovedAt()?->format(DATE_ATOM),
                'cancelled_at' => $act->getCancelledAt()?->format(DATE_ATOM),
                'lines' => $lines,
                'additional_works' => $additionalWorks,
            ];
        }

        return $this->json([
            'success' => true,
            'data' => $data,
            'total' => count($data),
        ]);
    }

    #[Route(
        '/api/estimates/{estimateId}/acts/available-additional-works',
        name: 'api_estimate_acts_available_additional_works',
        methods: ['GET']
    )]
    public function availableAdditionalWorks(
        int $estimateId,
        EntityManagerInterface $entityManager,
        ActAdditionalWorkRepository $repository,
    ): JsonResponse {
        $estimate = $entityManager
            ->getRepository(Estimate::class)
            ->find($estimateId);

        if (!$estimate) {
            return $this->json([
                'success' => false,
                'message' => 'Estimate not found.',
            ], 404);
        }

        $works = $repository->findAvailableForEstimate($estimateId);

        $data = [];

        foreach ($works as $work) {
            $data[] = [
                'id' => $work->getId(),
                'description' => $work->getDescription(),
                'unit' => $work->getUnit(),
                'qty' => $work->getQty(),
                'confirmed_at' => $work->getConfirmedAt()?->format(DATE_ATOM),
            ];
        }

        return $this->json([
            'success' => true,
            'data' => $data,
            'total' => count($data),
        ]);
    }

    #[Route(
        '/api/acts/{id}',
        name: 'api_acts_show',
        methods: ['GET']
    )]
    public function show(
        int $id,
        ActRepository $actRepository,
    ): JsonResponse {
        $act = $actRepository->findWithLines($id);

        if (!$act) {
            return $this->json([
                'success' => false,
                'message' => 'Act not found.',
            ], 404);
        }

        $lines = [];

        foreach ($act->getLines() as $line) {
            $lines[] = [
                'id' => $line->getId(),
                'estimate_line_id' => $line->getEstimateLine()->getId(),
                'description' => $line->getDescription(),
                'unit' => $line->getUnit(),
                'qty' => $line->getQty(),
                'unit_price' => $line->getUnitPrice(),
                'line_total' => $line->getLineTotal(),
            ];
        }

        $additionalWorks = [];

        foreach ($act->getAdditionalWorks() as $work) {
            $additionalWorks[] = [
                'id' => $work->getId(),
                'work_confirmation_id' => $work->getWorkConfirmation()->getId(),
                'description' => $work->getDescription(),
                'unit' => $work->getUnit(),
                'qty' => $work->getQty(),
                'unit_price' => $work->getUnitPrice(),
                'line_total' => $work->getLineTotal(),
            ];
        }

        return $this->json([
            'success' => true,
            'data' => [
                'id' => $act->getId(),
                'number' => $act->getNumber(),
                'status' => $act->getStatus(),
                'period_from' => $act->getPeriodFrom()->format('Y-m-d'),
                'period_to' => $act->getPeriodTo()->format('Y-m-d'),
                'subtotal' => $act->getSubtotal(),
                'vat_rate' => $act->getVatRate(),
                'vat_amount' => $act->getVatAmount(),
                'total' => $act->getTotal(),
                'created_at' => $act->getCreatedAt()?->format(DATE_ATOM),
                'sent_at' => $act->getSentAt()?->format(DATE_ATOM),
                'approved_at' => $act->getApprovedAt()?->format(DATE_ATOM),
                'cancelled_at' => $act->getCancelledAt()?->format(DATE_ATOM),
                'lines' => $lines,
                'additional_works' => $additionalWorks,
            ],
        ]);
    }

    #[Route(
        '/api/estimates/{estimateId}/acts',
        name: 'api_estimate_acts_create',
        methods: ['POST']
    )]
    public function create(
        int $estimateId,
        Request $request,
        ActService $actService,
    ): JsonResponse {
        try {
            $data = $request->toArray();

            $act = $actService->create(
                $estimateId,
                $data['items'] ?? [],
                $data['additional_work_ids'] ?? []
            );

            $lines = [];

            foreach ($act->getLines() as $line) {
                $lines[] = [
                    'id' => $line->getId(),
                    'estimate_line_id' => $line->getEstimateLine()->getId(),
                    'description' => $line->getDescription(),
                    'unit' => $line->getUnit(),
                    'qty' => $line->getQty(),
                    'unit_price' => $line->getUnitPrice(),
                    'line_total' => $line->getLineTotal(),
                ];
            }

            $additionalWorks = [];

            foreach ($act->getAdditionalWorks() as $work) {
                $additionalWorks[] = [
                    'id' => $work->getId(),
                    'work_confirmation_id' => $work->getWorkConfirmation()->getId(),
                    'description' => $work->getDescription(),
                    'unit' => $work->getUnit(),
                    'qty' => $work->getQty(),
                    'unit_price' => $work->getUnitPrice(),
                    'line_total' => $work->getLineTotal(),
                ];
            }

            return $this->json([
                'success' => true,
                'data' => [
                    'id' => $act->getId(),
                    'number' => $act->getNumber(),
                    'status' => $act->getStatus(),
                    'subtotal' => $act->getSubtotal(),
                    'vat_rate' => $act->getVatRate(),
                    'vat_amount' => $act->getVatAmount(),
                    'total' => $act->getTotal(),
                    'lines' => $lines,
                    'additional_works' => $additionalWorks,
                ],
            ], 201);
        } catch (\InvalidArgumentException $exception) {
            $status = 'Estimate not found.' === $exception->getMessage()
                ? 404
                : 422;

            return $this->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $status);
        } catch (\JsonException) {
            return $this->json([
                'success' => false,
                'message' => 'Invalid JSON payload.',
            ], 400);
        }
    }

    #[Route(
        '/api/acts/{id}/send',
        name: 'api_acts_send',
        methods: ['POST']
    )]
    public function send(
        int $id,
        ActStatusService $statusService,
    ): JsonResponse {
        return $this->changeStatus(
            fn () => $statusService->send($id)
        );
    }

    #[Route(
        '/api/acts/{id}/approve',
        name: 'api_acts_approve',
        methods: ['POST']
    )]
    public function approve(
        int $id,
        ActStatusService $statusService,
    ): JsonResponse {
        return $this->changeStatus(
            fn () => $statusService->approve($id)
        );
    }

    #[Route(
        '/api/acts/{id}/cancel',
        name: 'api_acts_cancel',
        methods: ['POST']
    )]
    public function cancel(
        int $id,
        ActStatusService $statusService,
    ): JsonResponse {
        return $this->changeStatus(
            fn () => $statusService->cancel($id)
        );
    }

    private function changeStatus(callable $operation): JsonResponse
    {
        try {
            $act = $operation();

            return $this->json([
                'success' => true,
                'data' => [
                    'id' => $act->getId(),
                    'number' => $act->getNumber(),
                    'status' => $act->getStatus(),
                    'sent_at' => $act->getSentAt()?->format(DATE_ATOM),
                    'approved_at' => $act->getApprovedAt()?->format(DATE_ATOM),
                    'cancelled_at' => $act->getCancelledAt()?->format(DATE_ATOM),
                ],
            ]);
        } catch (\InvalidArgumentException $exception) {
            $status = 'Act not found.' === $exception->getMessage()
                ? 404
                : 422;

            return $this->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $status);
        }
    }
}
