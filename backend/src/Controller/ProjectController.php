<?php

namespace App\Controller;

use App\Repository\EstimateRepository;
use App\Service\EstimateImportService;
use App\Service\MessageImportService;
use App\Service\WorkExtractionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/projects')]
class ProjectController extends AbstractController
{
    public function __construct(
        private readonly EstimateImportService $estimateImportService,
        private readonly MessageImportService $messageImportService,
        private readonly WorkExtractionService $workExtractionService,
        private readonly EstimateRepository $estimateRepository,
    ) {
    }

    #[Route('', name: 'api_projects_index', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $estimates = $this->estimateRepository->findBy(
            [],
            ['createdAt' => 'DESC']
        );

        $projects = [];

        foreach ($estimates as $estimate) {
            $projects[] = [
                'id' => $estimate->getId(),
                'name' => $estimate->getName(),
                'created_at' => $estimate->getCreatedAt()?->format(DATE_ATOM),
            ];
        }

        return $this->json([
            'success' => true,
            'data' => $projects,
        ]);
    }

    #[Route('', name: 'api_projects_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $estimateFile = $request->files->get('estimate');
        $messagesFile = $request->files->get('messages');

        if (
            !$estimateFile instanceof UploadedFile
            || !$messagesFile instanceof UploadedFile
        ) {
            return $this->json([
                'success' => false,
                'message' => 'Both estimate and messages JSON files are required.',
            ], 400);
        }

        if (
            'json' !== strtolower($estimateFile->getClientOriginalExtension())
            || 'json' !== strtolower($messagesFile->getClientOriginalExtension())
        ) {
            return $this->json([
                'success' => false,
                'message' => 'Only JSON files are allowed.',
            ], 400);
        }

        try {
            $estimateJson = file_get_contents($estimateFile->getPathname());
            $messagesJson = file_get_contents($messagesFile->getPathname());

            if (false === $estimateJson || false === $messagesJson) {
                throw new \RuntimeException('Unable to read uploaded files.');
            }

            $estimateData = json_decode(
                $estimateJson,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $messagesData = json_decode(
                $messagesJson,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (
                !is_array($estimateData)
                || array_is_list($estimateData)
                || !is_array($messagesData)
                || !array_is_list($messagesData)
                || empty($messagesData)
            ) {
                throw new \InvalidArgumentException('Invalid JSON structure.');
            }
        } catch (\Throwable $exception) {
            return $this->json([
                'success' => false,
                'message' => 'Invalid uploaded files: '.$exception->getMessage(),
            ], 400);
        }

        try {
            $estimate = $this->estimateImportService->import($estimateData);

            $messageImport = $this->messageImportService->import(
                $estimate,
                $messagesData
            );
        } catch (\Throwable $exception) {
            return $this->json([
                'success' => false,
                'message' => 'Project import failed: '.$exception->getMessage(),
            ], 422);
        }

        try {
            $extractionRun = $this->workExtractionService->extract(
                $estimate->getId()
            );

            $extraction = [
                'id' => $extractionRun->getId(),
                'status' => $extractionRun->getStatus(),
            ];
        } catch (\Throwable $exception) {
            $extraction = [
                'id' => null,
                'status' => 'failed',
                'error' => $exception->getMessage(),
            ];
        }

        return $this->json([
            'success' => true,
            'data' => [
                'estimate' => [
                    'id' => $estimate->getId(),
                    'name' => $estimate->getName(),
                ],
                'messages' => $messageImport,
                'extraction' => $extraction,
            ],
        ], 201);
    }
}
