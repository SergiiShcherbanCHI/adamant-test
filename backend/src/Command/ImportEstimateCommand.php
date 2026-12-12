<?php

namespace App\Command;

use App\Entity\Estimate;
use App\Entity\EstimateLine;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
	name: 'app:import-estimate',
	description: 'Import estimate and its lines from JSON'
)]
class ImportEstimateCommand extends Command
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
	) {
		parent::__construct();
	}

	protected function execute(
		InputInterface $input,
		OutputInterface $output
	): int {
		$io = new SymfonyStyle($input, $output);

		$filePath = dirname(__DIR__, 3) . '/dani/koshtorys.json';

		if (!is_file($filePath)) {
			$io->error(sprintf('File not found: %s', $filePath));
			return Command::FAILURE;
		}

		$json = file_get_contents($filePath);

		if ($json === false) {
			$io->error('Unable to read JSON file.');
			return Command::FAILURE;
		}

		try {
			$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
		} catch (\JsonException $exception) {
			$io->error('Invalid JSON: ' . $exception->getMessage());
			return Command::FAILURE;
		}

		if (
			empty($data['object'])
			|| empty($data['lines'])
			|| !isset($data['vat_rate'])
		) {
			$io->error('JSON structure is invalid.');
			return Command::FAILURE;
		}

		$existingEstimate = $this->entityManager
			->getRepository(Estimate::class)
			->findOneBy(['name' => $data['object']]);

		if ($existingEstimate !== null) {
			$io->warning('This estimate has already been imported.');
			return Command::SUCCESS;
		}

		$estimate = new Estimate();
		$estimate
			->setName($data['object'])
			->setAddress('Не вказано')
			->setArea('180.00')
			->setVatRate((string) $data['vat_rate'])
			->setCreatedAt(new \DateTimeImmutable());

		$this->entityManager->persist($estimate);

		$connection = $this->entityManager->getConnection();
		$connection->beginTransaction();

		try {
			foreach ($data['lines'] as $index => $lineData) {
				if (
					!isset(
						$lineData['name'],
						$lineData['unit'],
						$lineData['qty'],
						$lineData['price']
					)
				) {
					throw new \RuntimeException(
						sprintf('Invalid estimate line at index %d.', $index)
					);
				}

				$line = new EstimateLine();
				$line
					->setEstimate($estimate)
					->setDescription($lineData['name'])
					->setUnit($lineData['unit'])
					->setPlannedQty(number_format((float) $lineData['qty'], 3, '.', ''))
					->setUnitPrice((string) $lineData['price'])
					->setPosition((int) ($lineData['id'] ?? $index + 1));

				$this->entityManager->persist($line);
			}

			$this->entityManager->flush();
			$connection->commit();
		} catch (\Throwable $exception) {
			$connection->rollBack();
			$io->error('Import failed: ' . $exception->getMessage());

			return Command::FAILURE;
		}

		$io->success(sprintf(
			'Imported estimate "%s" with %d lines.',
			$estimate->getName(),
			count($data['lines'])
		));

		return Command::SUCCESS;
	}
}
