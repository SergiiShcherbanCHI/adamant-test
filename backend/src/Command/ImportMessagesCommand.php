<?php

namespace App\Command;

use App\Entity\ChatMessage;
use App\Entity\Estimate;
use App\Entity\TeamMember;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\KernelInterface;

#[AsCommand(
	name: 'app:import-messages',
	description: 'Import team messages from JSON'
)]
class ImportMessagesCommand extends Command
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly KernelInterface $kernel,
	) {
		parent::__construct();
	}

	protected function execute(
		InputInterface $input,
		OutputInterface $output
	): int {
		$io = new SymfonyStyle($input, $output);

		$filePath = dirname($this->kernel->getProjectDir())
			. '/dani/povidomlennya.json';

		if (!is_file($filePath)) {
			$io->error(sprintf('File not found: %s', $filePath));
			return Command::FAILURE;
		}

		try {
			$json = file_get_contents($filePath);

			if ($json === false) {
				throw new \RuntimeException('Unable to read JSON file.');
			}

			$messages = json_decode(
				$json,
				true,
				512,
				JSON_THROW_ON_ERROR
			);
		} catch (\Throwable $exception) {
			$io->error($exception->getMessage());
			return Command::FAILURE;
		}

		if (!is_array($messages) || !array_is_list($messages)) {
			$io->error('Invalid messages JSON structure.');
			return Command::FAILURE;
		}

		$estimate = $this->entityManager
			->getRepository(Estimate::class)
			->find(1);

		if ($estimate === null) {
			$io->error('Estimate with ID 1 was not found.');
			return Command::FAILURE;
		}

		$connection = $this->entityManager->getConnection();

		$imported = 0;
		$skipped = 0;

		$connection->beginTransaction();

		try {
			$teamMembers = [];

			$roles = [
				'petro' => 'foreman',
				'ivan' => 'worker',
				'oleksandr' => 'engineer',
				'olena' => 'customer',
			];

			foreach ($messages as $index => $messageData) {
				if (
					empty($messageData['id'])
					|| empty($messageData['author'])
					|| empty($messageData['sent_at'])
					|| !isset($messageData['text'])
				) {
					throw new \RuntimeException(
						sprintf('Invalid message at index %d.', $index)
					);
				}

				$author = $messageData['author'];

				// Find or create team member.
				if (!isset($teamMembers[$author])) {
					$member = $this->entityManager
						->getRepository(TeamMember::class)
						->findOneBy([
							'estimate' => $estimate,
							'name' => $author,
						]);

					if ($member === null) {
						$member = new TeamMember();

						$member
							->setEstimate($estimate)
							->setName($author);

						$this->entityManager->persist($member);
					}

					$member->setRole($roles[$author] ?? 'participant');

					$teamMembers[$author] = $member;
				}

				// Skip already imported messages.
				$existingMessage = $this->entityManager
					->getRepository(ChatMessage::class)
					->findOneBy([
						'estimate' => $estimate,
						'externalId' => $messageData['id'],
					]);

				if ($existingMessage !== null) {
					$skipped++;
					continue;
				}

				$sentAt = new \DateTimeImmutable(
					$messageData['sent_at']
				);

				$sentAt = $sentAt->setTimezone(
					new \DateTimeZone('UTC')
				);

				$fingerprint = hash(
					'sha256',
					$author . "\0"
					. $sentAt->format('Y-m-d H:i:s') . "\0"
					. $messageData['text']
				);

				$message = new ChatMessage();

				$message
					->setEstimate($estimate)
					->setTeamMember($teamMembers[$author])
					->setExternalId($messageData['id'])
					->setFingerprint($fingerprint)
					->setContent($messageData['text'])
					->setSentAt($sentAt)
					->setRawPayload($messageData)
					->setCreatedAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

				$this->entityManager->persist($message);

				$imported++;
			}

			$this->entityManager->flush();
			$connection->commit();
		} catch (\Throwable $exception) {
			$connection->rollBack();
			$this->entityManager->clear();

			$io->error('Import failed: ' . $exception->getMessage());

			return Command::FAILURE;
		}

		$io->success([
			sprintf('Imported messages: %d', $imported),
			sprintf('Skipped messages: %d', $skipped),
			sprintf('Total messages in source: %d', count($messages)),
		]);

		return Command::SUCCESS;
	}
}
