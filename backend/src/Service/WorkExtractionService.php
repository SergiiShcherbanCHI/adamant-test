<?php

namespace App\Service;

use App\Entity\ChatMessage;
use App\Entity\Estimate;
use App\Entity\EstimateLine;
use App\Entity\ExtractionRun;
use App\Entity\WorkProposal;
use App\Repository\ChatMessageRepository;
use App\Repository\EstimateLineRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

readonly class WorkExtractionService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AiClientService $aiClient,
        private ChatMessageRepository $chatMessageRepository,
        private EstimateLineRepository $estimateLineRepository,
    ) {
    }

    /**
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     * @throws \JsonException
     * @throws \DateMalformedStringException
     * @throws TransportExceptionInterface
     * @throws \Throwable
     * @throws ServerExceptionInterface
     */
    public function extract(int $estimateId): ExtractionRun
    {
        $estimate = $this->entityManager
            ->getRepository(Estimate::class)
            ->find($estimateId);

        if (!$estimate) {
            throw new \RuntimeException(sprintf('Estimate #%d was not found.', $estimateId));
        }

        $this->assertExtractionAllowed($estimateId);

        $messages = $this->chatMessageRepository
            ->findForEstimate($estimateId);

        $estimateLines = $this->estimateLineRepository
            ->findForEstimate($estimateId);

        if ([] === $messages) {
            throw new \RuntimeException('No messages found for this estimate.');
        }

        if ([] === $estimateLines) {
            throw new \RuntimeException('No estimate lines found.');
        }

        $run = new ExtractionRun()
            ->setEstimate($estimate)
            ->setStatus('running')
            ->setStartedAt(new \DateTimeImmutable());

        $this->entityManager->persist($run);
        $this->entityManager->flush();

        try {
            $messageMap = $this->buildMessageMap($messages);

            $prompt = $this->buildPrompt(
                $estimate,
                $messages,
                $estimateLines
            );

            $aiResponse = $this->aiClient->generateText($prompt);
            $data = $this->decodeResponse($aiResponse);

            if (!isset($data['proposals']) || !is_array($data['proposals'])) {
                throw new \RuntimeException('AI response must contain a proposals array.');
            }

            $lineMap = [];

            foreach ($estimateLines as $line) {
                $lineId = $line->getId();

                if (null === $lineId) {
                    throw new \RuntimeException('Estimate line must be persisted before extraction.');
                }

                $lineMap[$lineId] = $line;
                $lineMap[$line->getId()] = $line;
            }

            $proposals = [];

            foreach ($data['proposals'] as $item) {
                if (!is_array($item)) {
                    throw new \RuntimeException('Invalid proposal structure returned by AI.');
                }

                $proposals[] = $this->createProposal(
                    $item,
                    $run,
                    $messageMap,
                    $lineMap
                );
            }

            $run
                ->setRawResponse($data)
                ->setStatus('succeeded')
                ->setFinishedAt(new \DateTimeImmutable());

            foreach ($proposals as $proposal) {
                $this->entityManager->persist($proposal);
            }

            $this->entityManager->flush();

            return $run;
        } catch (\Throwable $exception) {
            $run
                ->setStatus('failed')
                ->setError($exception->getMessage())
                ->setFinishedAt(new \DateTimeImmutable());

            $this->entityManager->flush();

            throw $exception;
        }
    }

    private function assertExtractionAllowed(int $estimateId): void
    {
        // Repeated extraction is temporarily allowed for testing.
    }

    /**
     * @param ChatMessage[] $messages
     *
     * @return array<string, ChatMessage>
     */
    private function buildMessageMap(array $messages): array
    {
        $map = [];

        foreach ($messages as $message) {
            $externalId = $message->getExternalId();

            if (null === $externalId || '' === $externalId) {
                throw new \RuntimeException(sprintf('Message #%d has no external ID.', $message->getId()));
            }

            $map[$externalId] = $message;
        }

        return $map;
    }

    /**
     * @param ChatMessage[]  $messages
     * @param EstimateLine[] $estimateLines
     *
     * @throws \JsonException
     */
    private function buildPrompt(
        Estimate $estimate,
        array $messages,
        array $estimateLines,
    ): string {
        $conversation = [];

        foreach ($messages as $message) {
            $member = $message->getTeamMember();

            $conversation[] = [
                'id' => $message->getExternalId(),
                'date' => $message->getSentAt()?->format('Y-m-d H:i:s'),
                'author' => $member?->getName() ?? 'Unknown',
                'role' => $member?->getRole() ?? 'unknown',
                'content' => $message->getContent(),
            ];
        }

        $lines = [];

        foreach ($estimateLines as $line) {
            $lines[] = [
                'id' => $line->getId(),
                'description' => $line->getDescription(),
                'unit' => $line->getUnit(),
                'planned_qty' => $line->getPlannedQty(),
                'unit_price' => $line->getUnitPrice(),
            ];
        }

        $context = [
            'estimate' => [
                'id' => $estimate->getId(),
                'name' => $estimate->getName(),
                'address' => $estimate->getAddress(),
            ],
            'estimate_lines' => $lines,
            'conversation' => $conversation,
        ];

        return <<<'PROMPT'
You are an expert construction project work analyst.

Analyze the complete conversation and the provided project estimate.

Your task is to identify actual completed work activities and create
structured proposals for an engineer to review.

GENERAL ANALYSIS RULES:

1. Analyze the entire conversation as a chronological sequence.
   Do not analyze messages independently.
2. Use only the message IDs and estimate line IDs provided in the input.
   Never invent IDs.
3. Every proposal must reference all messages that provide evidence
   for the identified work.
4. Distinguish completed work from requests, plans, promises,
   questions, discussions, material deliveries and incomplete activities.
5. A request or intention to perform work is not evidence that
   the work has been completed.
6. Do not treat delivered materials as completed work.
7. Do not invent quantities, units, materials or work descriptions.
8. If a message contains several independent work activities,
   create a separate proposal for each activity.
9. Do not omit identifiable work merely because another activity
   in the same message is ambiguous.

CONVERSATION CONSISTENCY:

10. Consider corrections, clarifications and updates from later messages.
    When a later message corrects earlier information, use the corrected
    information.
11. Include both the original and correcting message IDs as evidence
    when both are relevant.
12. Detect forwarded messages, repetitions and duplicates.
    The same completed work must never be counted more than once.
13. A repeated report or confirmation does not represent additional work
    unless the conversation explicitly establishes a new activity.
14. Do not add quantities from messages that describe the same work.

WORK CLASSIFICATION:

15. Classify work covered by a sufficiently matching estimate line
    as "estimate" and provide its valid estimate_line_id.
16. Classify clearly identified completed work as "additional"
    only when it is clearly outside the provided estimate.
    In this case estimate_line_id must be null.
17. Use "unclassified" when the work or its relationship to the estimate
    cannot be reliably determined.
18. Do not select an estimate line based only on superficial similarity.
19. If the work is identifiable and completed but its estimate
    classification is uncertain, preserve the work in a proposal
    and explain what needs clarification.
20. Do not invent an estimate line or assume that similar descriptions
    necessarily represent the same activity.

QUANTITIES:

21. Preserve the actual completed quantity.
22. Never silently limit a quantity to the planned estimate quantity.
23. Do not combine quantities belonging to different activities.
24. Use numeric quantities.
25. Use "0" only when the quantity cannot be determined.
26. If the quantity is known but another important detail is unclear,
    preserve the known quantity and use status "needs_info".
27. Do not infer missing quantities from the estimate.

REWORK AND REPEATED ACTIVITIES:

28. Distinguish new work from modification, relocation,
    replacement, correction or rework of previously completed work.
29. Do not count rework as new installation.
30. If a conversation describes both new work and rework,
    create separate proposals.
31. Do not assume who is responsible for rework unless the conversation
    explicitly establishes responsibility.
32. Do not decide whether rework should be paid for or included
    in an act. This is an engineer's decision.

PROPOSAL STATUS:

33. Every proposal must have status "pending" or "needs_info".
34. Use "pending" when the work can be identified and classified
    sufficiently for engineer review.
35. Use "needs_info" when important information is missing
    or requires clarification.
36. Explain the missing information in the question field.
37. Never automatically confirm work.

OUTPUT REQUIREMENTS:

38. Return valid JSON only.
39. Do not return Markdown, explanations outside JSON,
    comments or code fences.
40. Follow the exact JSON structure below.
41. Use null when a field has no applicable value.
42. Keep raw_text concise and explain the identified activity
    using information from the source messages.

Return this exact JSON structure:

{
  "proposals": [
    {
      "source_message_ids": ["provided_message_id"],
      "work_type": "estimate",
      "estimate_line_id": 1,
      "status": "pending",
      "proposed_qty": "10.000",
      "raw_text": "Description of the identified completed work.",
      "question": null
    }
  ]
}

If no completed work can be reliably identified, return:

{
  "proposals": []
}
PROMPT
            ."\n\n"
            .json_encode(
                $context,
                JSON_UNESCAPED_UNICODE
                | JSON_PRETTY_PRINT
                | JSON_THROW_ON_ERROR
            );
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \JsonException
     */
    private function decodeResponse(string $response): array
    {
        $response = trim($response);

        $response = preg_replace(
            '/^```(?:json)?\s*|\s*```$/i',
            '',
            $response
        );

        $data = json_decode(
            $response,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($data)) {
            throw new \RuntimeException('AI returned invalid JSON structure.');
        }

        return $data;
    }

    /**
     * @param array<string, mixed>       $item
     * @param array<string, ChatMessage> $messageMap
     * @param array<int, EstimateLine>   $lineMap
     */
    private function createProposal(
        array $item,
        ExtractionRun $run,
        array $messageMap,
        array $lineMap,
    ): WorkProposal {
        $sourceIds = $item['source_message_ids'] ?? [];

        if (!is_array($sourceIds) || [] === $sourceIds) {
            throw new \RuntimeException('Proposal must contain source_message_ids.');
        }

        foreach ($sourceIds as $sourceId) {
            if (!is_string($sourceId) || !isset($messageMap[$sourceId])) {
                throw new \RuntimeException('Invalid or unknown source message ID.');
            }
        }

        $sourceIds = array_values(array_unique($sourceIds));

        $workType = $item['work_type'] ?? null;

        if (!in_array($workType, ['estimate', 'additional', 'unclassified'], true)) {
            throw new \RuntimeException('Invalid proposal work_type.');
        }

        $status = $item['status'] ?? null;

        if (!in_array($status, ['pending', 'needs_info'], true)) {
            throw new \RuntimeException('Invalid proposal status.');
        }

        $estimateLine = null;
        $estimateLineId = $item['estimate_line_id'] ?? null;

        if ('estimate' === $workType) {
            if (!is_numeric($estimateLineId) || !isset($lineMap[(int) $estimateLineId])) {
                throw new \RuntimeException('Invalid estimate_line_id.');
            }

            $estimateLine = $lineMap[(int) $estimateLineId];
        } elseif (null !== $estimateLineId) {
            throw new \RuntimeException('Only estimate proposals may reference an estimate line.');
        }

        $quantity = $item['proposed_qty'] ?? '0';

        if (!is_numeric($quantity) || (float) $quantity < 0) {
            throw new \RuntimeException('Invalid proposed quantity.');
        }

        $primaryMessage = $messageMap[$sourceIds[0]];

        return new WorkProposal()
            ->setChatMessage($primaryMessage)
            ->setExtractionRun($run)
            ->setEstimateLine($estimateLine)
            ->setWorkType($workType)
            ->setStatus($status)
            ->setProposedQty(number_format((float) $quantity, 3, '.', ''))
            ->setRawText($item['raw_text'] ?? null)
            ->setQuestion($item['question'] ?? null)
            ->setSourceMessageIds($sourceIds)
            ->setCreatedAt(new \DateTimeImmutable());
    }
}
