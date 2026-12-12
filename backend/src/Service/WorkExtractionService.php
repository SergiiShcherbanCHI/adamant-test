<?php

namespace App\Service;

use App\Entity\Estimate;
use App\Entity\ExtractionRun;
use App\Entity\WorkProposal;
use App\Repository\ChatMessageRepository;
use App\Repository\EstimateLineRepository;
use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use JsonException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Throwable;

readonly class WorkExtractionService
{
	public function __construct(
		private EntityManagerInterface $entityManager,
		private AiClient               $aiClient,
		private ChatMessageRepository  $chatMessageRepository,
		private EstimateLineRepository $estimateLineRepository,
	) {
	}

	/**
	 * @throws RedirectionExceptionInterface
	 * @throws DecodingExceptionInterface
	 * @throws ClientExceptionInterface
	 * @throws JsonException
	 * @throws DateMalformedStringException
	 * @throws TransportExceptionInterface
	 * @throws Throwable
	 * @throws ServerExceptionInterface
	 */
	public function extract(int $estimateId): ExtractionRun
	{
		$estimate = $this->entityManager
			->getRepository(Estimate::class)
			->find($estimateId);

		if (!$estimate) {
			throw new RuntimeException(
				sprintf('Estimate #%d was not found.', $estimateId)
			);
		}

		$this->assertExtractionAllowed($estimateId);

		$messages = $this->chatMessageRepository
			->findForEstimate($estimateId);

		$estimateLines = $this->estimateLineRepository
			->findForEstimate($estimateId);

		if ($messages === []) {
			throw new RuntimeException('No messages found for this estimate.');
		}

		if ($estimateLines === []) {
			throw new RuntimeException('No estimate lines found.');
		}

		$run = new ExtractionRun()
			->setEstimate($estimate)
			->setStatus('running')
			->setStartedAt(new DateTimeImmutable());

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
				throw new RuntimeException(
					'AI response must contain a proposals array.'
				);
			}

			$lineMap = [];

			foreach ($estimateLines as $line) {
				$lineMap[$line->getId()] = $line;
			}

			$proposals = [];

			foreach ($data['proposals'] as $item) {
				if (!is_array($item)) {
					throw new RuntimeException(
						'Invalid proposal structure returned by AI.'
					);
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
				->setFinishedAt(new DateTimeImmutable());

			foreach ($proposals as $proposal) {
				$this->entityManager->persist($proposal);
			}

			$this->entityManager->flush();

			return $run;
		} catch (Throwable $exception) {
			$run
				->setStatus('failed')
				->setError($exception->getMessage())
				->setFinishedAt(new DateTimeImmutable());

			$this->entityManager->flush();

			throw $exception;
		}
	}

	private function assertExtractionAllowed(int $estimateId): void
	{
		// Repeated extraction is temporarily allowed for testing.
	}

	private function buildMessageMap(array $messages): array
	{
		$map = [];

		foreach ($messages as $message) {
			$externalId = $message->getExternalId();

			if ($externalId === null || $externalId === '') {
				throw new RuntimeException(
					sprintf(
						'Message #%d has no external ID.',
						$message->getId()
					)
				);
			}

			$map[$externalId] = $message;
		}

		return $map;
	}

	/**
	 * @throws JsonException
	 */
	private function buildPrompt(
		Estimate $estimate,
		array $messages,
		array $estimateLines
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
You are an expert construction work analyst.

Analyze the COMPLETE conversation together with the estimate.
Your task is to identify completed work activities and prepare proposals
for an engineer to review.

IMPORTANT RULES:

1. Analyze the entire conversation, not individual messages in isolation.
2. Use message IDs as references. Never invent message IDs or estimate line IDs.
3. source_message_ids must contain all messages relevant to the proposal.
4. If a later message corrects an earlier quantity, use the corrected
   quantity instead of the original one. Include both message IDs as evidence.
5. Forwarded, repeated or duplicated messages must never be counted
   as separate work. Count the actual work only once.
6. When a message repeats information from an earlier message,
   do not add its quantities again, even if it has a different message ID.
7. Distinguish completed work from requests, plans, delivered materials,
   questions and incomplete activities.
8. A customer request does not mean that work has been completed.
9. Delivered materials are not completed installation work.
10. Do not assume quantities or material types that are unclear.
11. Match work to an estimate line only when the match is sufficiently clear.
12. Work covered by the estimate must have work_type "estimate"
    and a valid estimate_line_id.
13. If work is clearly identified and completed but is not covered
    by the estimate, use work_type "additional"
    and estimate_line_id null.
14. Use work_type "unclassified" only when the type of work itself
    cannot be reliably determined.
15. Never automatically confirm work. Every proposal must have status
    "pending" or "needs_info".
16. Do not silently cap quantities at the planned estimate quantity.
    Report actual quantities even when they exceed the plan.
17. Do not create proposals for materials, duplicate messages,
    or activities that are explicitly not yet completed.
18. Keep quantities numeric. Use 0 only when the quantity itself
    cannot be determined.
19. If one message describes several different activities,
    create a separate proposal for each activity.
20. Installation of new equipment and rework of previously installed
    equipment are different activities.
21. Relocation, reinstallation, correction or rework of already installed
    equipment must not be counted as new installation.
    Create a separate proposal describing the rework.
22. Do not determine who is responsible for rework unless the conversation
    explicitly states it. The engineer will decide whether it should
    be included in the estimate or an act.
23. If a message describes both new installation and rework,
    create separate proposals with separate quantities.
24. Do not omit an activity just because another activity in the same
    message is easier to classify.
25. If the work is completed and its quantity is known, but its material
    type or estimate classification is unclear, preserve the actual
    quantity in a separate proposal with status "needs_info".
    Do not assign an unsupported estimate line.
26. When the work itself is clearly identified but its estimate coverage
    is uncertain, prefer "additional" only if it is clearly not covered
    by the provided estimate. Otherwise use "unclassified" and explain
    what needs clarification.

IMPORTANT EXAMPLES:

- If message m05 reports 40 m of cable 3x2.5 and a later message m11
  corrects this to 35 m, use 35 m, not 75 m.
- If message m15 is a forwarded duplicate of m05, do not count
  its quantities again.
- If message m08 reports 45 m of cable without specifying its type,
  create a separate unclassified proposal with status needs_info,
  proposed_qty "45.000", and ask for the cable type.
- If message m09 reports 6 newly installed sockets and 2 previously
  installed sockets that were relocated at the customer's request,
  create two separate proposals:
  1. New installation of 6 sockets.
  2. Rework / relocation of 2 previously installed sockets.
  Do not count the relocated sockets as new installations.
- If completed internet sockets or motion sensors are not covered
  by any estimate line, classify them as additional work.
- If a customer only requests additional sockets and there is no
  evidence that they were installed, do not count them as completed work.

Return valid JSON only. Do not use Markdown or code fences.

Return this exact JSON structure:

{
  "proposals": [
    {
      "source_message_ids": ["m01", "m02"],
      "work_type": "estimate",
      "estimate_line_id": 1,
      "status": "pending",
      "proposed_qty": "140.000",
      "raw_text": "Short explanation of the identified work.",
      "question": null
    }
  ]
}

The source data follows:
PROMPT
			. "\n\n"
			. json_encode(
				$context,
				JSON_UNESCAPED_UNICODE
				| JSON_PRETTY_PRINT
				| JSON_THROW_ON_ERROR
			);
	}

	/**
	 * @throws JsonException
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
			throw new RuntimeException('AI returned invalid JSON structure.');
		}

		return $data;
	}

	private function createProposal(
		array $item,
		ExtractionRun $run,
		array $messageMap,
		array $lineMap
	): WorkProposal {
		$sourceIds = $item['source_message_ids'] ?? [];

		if (!is_array($sourceIds) || $sourceIds === []) {
			throw new RuntimeException(
				'Proposal must contain source_message_ids.'
			);
		}

		$sourceIds = array_values(array_unique($sourceIds));

		foreach ($sourceIds as $sourceId) {
			if (!is_string($sourceId) || !isset($messageMap[$sourceId])) {
				throw new RuntimeException(
					sprintf('Unknown source message ID: %s',  $sourceId)
				);
			}
		}

		$workType = $item['work_type'] ?? null;

		if (!in_array($workType, ['estimate', 'additional', 'unclassified'], true)) {
			throw new RuntimeException('Invalid proposal work_type.');
		}

		$status = $item['status'] ?? null;

		if (!in_array($status, ['pending', 'needs_info'], true)) {
			throw new RuntimeException('Invalid proposal status.');
		}

		$estimateLine = null;
		$estimateLineId = $item['estimate_line_id'] ?? null;

		if ($workType === 'estimate') {
			if (!is_numeric($estimateLineId) || !isset($lineMap[(int) $estimateLineId])) {
				throw new RuntimeException('Invalid estimate_line_id.');
			}

			$estimateLine = $lineMap[(int) $estimateLineId];
		} elseif ($estimateLineId !== null) {
			throw new RuntimeException(
				'Only estimate proposals may reference an estimate line.'
			);
		}

		$quantity = $item['proposed_qty'] ?? '0';

		if (!is_numeric($quantity) || (float) $quantity < 0) {
			throw new RuntimeException('Invalid proposed quantity.');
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
			->setCreatedAt(new DateTimeImmutable());
	}
}