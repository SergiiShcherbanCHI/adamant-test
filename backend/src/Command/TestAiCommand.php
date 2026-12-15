<?php

namespace App\Command;

use App\Service\AiClientService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:test-gemini',
    description: 'Tests connection to AI API'
)]
class TestAiCommand extends Command
{
    public function __construct(
        private readonly AiClientService $aiClient,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        $output->writeln('Connecting to AI...');

        try {
            $text = $this->aiClient->generateText(
                'Reply with exactly this word: OK'
            );

            $output->writeln('<info>AI connection successful!</info>');
            $output->writeln('Model response: '.$text);

            return Command::SUCCESS;
        } catch (\Throwable $exception) {
            $output->writeln('<error>AI connection failed:</error>');
            $output->writeln($exception->getMessage());

            return Command::FAILURE;
        }
    }
}
