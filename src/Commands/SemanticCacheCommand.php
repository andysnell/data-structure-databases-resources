<?php

declare(strict_types=1);

namespace WickedByte\App\Commands;

use Redis;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use WickedByte\App\Embedding\EmbeddingClientInterface;
use WickedByte\App\Examples\SemanticCache;

#[AsCommand(
    name: 'semantic-cache',
    description: 'Demonstrate semantic caching: a cache miss seeds the cache, then semantically-similar prompts hit it.',
)]
final class SemanticCacheCommand extends Command
{
    public function __construct(
        private readonly Redis $redis,
        private readonly EmbeddingClientInterface $embeddings,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('prompt', InputArgument::REQUIRED, 'The user prompt to answer.');
        $this->addOption('key', 'k', InputOption::VALUE_REQUIRED, 'Vector Set key for the cache.', 'demo:semantic-cache');
        $this->addOption('threshold', 't', InputOption::VALUE_REQUIRED, 'Cosine similarity threshold for a cache hit.', '0.9');
        $this->addOption('reset', 'r', InputOption::VALUE_NONE, 'Clear the cache before running.');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $prompt = $input->getArgument('prompt');
        \assert(\is_string($prompt));

        $key = $input->getOption('key');
        \assert(\is_string($key));

        $thresholdOption = $input->getOption('threshold');
        \assert(\is_string($thresholdOption) || \is_numeric($thresholdOption));
        $threshold = (float) $thresholdOption;

        $cache = new SemanticCache(
            redis: $this->redis,
            embeddings: $this->embeddings,
            responder: static fn(string $p): string
                => sprintf('[answer for: %s] — generated at ', $p) . date('c'),
            key: $key,
            threshold: $threshold,
        );

        if ((bool) $input->getOption('reset')) {
            $cache->clear();
            $output->writeln('<comment>Cache cleared.</comment>');
        }

        $response = $cache->ask($prompt);
        $verdict = $cache->hits > 0 ? '<info>HIT</info>' : '<comment>MISS</comment>';

        $output->writeln(sprintf('Prompt:   %s', $prompt));
        $output->writeln(sprintf('Verdict:  %s', $verdict));
        $output->writeln(sprintf('Response: %s', $response));

        return self::SUCCESS;
    }
}
