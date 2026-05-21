<?php

declare(strict_types=1);

namespace WickedByte\App\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use WickedByte\App\Embedding\EmbeddingClient;

#[AsCommand(name: 'embed', description: 'Fetch an embedding vector for the given input string.')]
final class EmbedCommand extends Command
{
    public function __construct(private readonly EmbeddingClient $client)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('input', InputArgument::REQUIRED, 'String to embed.');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $text = $input->getArgument('input');
        \assert(\is_string($text));

        $vector = $this->client->fetch($text);
        $output->writeln(\json_encode($vector, \JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
