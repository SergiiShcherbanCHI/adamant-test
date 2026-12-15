<?php

namespace App\Command;

use App\Service\WorkExtractionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:extract-work',
    description: 'Analyze estimate messages and create AI work proposals.'
)]
class ExtractWorkCommand extends Command
{
    public function __construct(
        private readonly WorkExtractionService $workExtractionService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'estimateId',
            InputArgument::REQUIRED,
            'Estimate ID to analyze.'
        );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $estimateId = (int) $input->getArgument('estimateId');

        try {
            $output->writeln(sprintf(
                '<info>Starting AI extraction for estimate #%d...</info>',
                $estimateId
            ));

            $run = $this->workExtractionService->extract($estimateId);

            $output->writeln('');
            $output->writeln('<info>Extraction completed successfully.</info>');
            $output->writeln(sprintf('Run ID: %d', $run->getId()));
            $output->writeln(sprintf('Status: %s', $run->getStatus()));

            return Command::SUCCESS;
        } catch (\Throwable $exception) {
            $output->writeln('');
            $output->writeln(sprintf(
                '<error>Extraction failed: %s</error>',
                $exception->getMessage()
            ));

            return Command::FAILURE;
        }
    }
}
