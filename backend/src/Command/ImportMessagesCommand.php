<?php

namespace App\Command;

use App\Repository\EstimateRepository;
use App\Service\MessageImportService;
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
        private readonly MessageImportService $importService,
        private readonly EstimateRepository $estimateRepository,
        private readonly KernelInterface $kernel,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $io = new SymfonyStyle($input, $output);

        $filePath = dirname($this->kernel->getProjectDir())
            .'/dani/povidomlennya.json';

        if (!is_file($filePath)) {
            $io->error(sprintf('File not found: %s', $filePath));

            return Command::FAILURE;
        }

        try {
            $json = file_get_contents($filePath);

            if (false === $json) {
                throw new \RuntimeException('Unable to read JSON file.');
            }

            $messages = json_decode(
                $json,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($messages) || !array_is_list($messages)) {
                throw new \InvalidArgumentException('Invalid messages JSON structure.');
            }

            $estimate = $this->estimateRepository->find(1);

            if (null === $estimate) {
                throw new \RuntimeException('Estimate with ID 1 was not found.');
            }

            $result = $this->importService->import(
                $estimate,
                $messages
            );
        } catch (\Throwable $exception) {
            $io->error('Import failed: '.$exception->getMessage());

            return Command::FAILURE;
        }

        $io->success([
            sprintf('Imported messages: %d', $result['imported']),
            sprintf('Skipped messages: %d', $result['skipped']),
            sprintf('Total messages in source: %d', $result['total']),
        ]);

        return Command::SUCCESS;
    }
}
