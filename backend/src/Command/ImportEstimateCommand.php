<?php

namespace App\Command;

use App\Service\EstimateImportService;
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
        private readonly EstimateImportService $importService,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $io = new SymfonyStyle($input, $output);

        $filePath = dirname(__DIR__, 3).'/dani/koshtorys.json';

        if (!is_file($filePath)) {
            $io->error(sprintf('File not found: %s', $filePath));

            return Command::FAILURE;
        }

        try {
            $json = file_get_contents($filePath);

            if (false === $json) {
                throw new \RuntimeException('Unable to read JSON file.');
            }

            $data = json_decode(
                $json,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $estimate = $this->importService->import($data);
        } catch (\Throwable $exception) {
            $io->error('Import failed: '.$exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Imported estimate "%s" with ID %d.',
            $estimate->getName(),
            $estimate->getId()
        ));

        return Command::SUCCESS;
    }
}
