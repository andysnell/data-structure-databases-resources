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
use WickedByte\App\Examples\VectorSearch;

#[AsCommand(
    name: 'vector-search',
    description: 'Index a small corpus of phrases into a Redis Vector Set, then run a semantic-similarity query.',
)]
final class VectorSearchCommand extends Command
{
    private const array CORPUS = [
        'php-news' => 'PHP 8.5 has been released with new typed properties.',
        'redis-news' => 'Redis 8 ships JSON, Time Series, and Vector Sets in core.',
        'sf-news' => 'Symfony Messenger integrates with Redis Streams.',
        'js-news' => 'Bun 1.0 challenges Node.js for server-side JavaScript.',
        'food' => 'Tacos al pastor are seasoned pork served on small corn tortillas.',
        'coffee' => 'Espresso is brewed by forcing hot water through finely-ground coffee beans.',
    ];

    public function __construct(
        private readonly Redis $redis,
        private readonly EmbeddingClientInterface $embeddings,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('query', InputArgument::REQUIRED, 'Phrase to search for.');
        $this->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'How many matches to return.', '3');
        $this->addOption('key', 'k', InputOption::VALUE_REQUIRED, 'Vector Set key to use.', 'demo:vector-search');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $query = $input->getArgument('query');
        \assert(\is_string($query));

        $limitOption = $input->getOption('limit');
        \assert(\is_string($limitOption) || \is_numeric($limitOption));
        $limit = (int) $limitOption;

        $key = $input->getOption('key');
        \assert(\is_string($key));

        $search = new VectorSearch($this->redis, $this->embeddings, $key);
        $search->clear();

        foreach (self::CORPUS as $id => $text) {
            $search->index($id, $text);
        }

        $results = $search->search($query, $limit);

        $output->writeln(sprintf('<info>Query:</info> %s', $query));
        $output->writeln('');
        if ($results === []) {
            $output->writeln('<comment>No matches.</comment>');
            return self::SUCCESS;
        }

        foreach ($results as $hit) {
            $output->writeln(sprintf(
                '  <comment>%5.3f</comment>  <info>%s</info>  %s',
                $hit['score'],
                $hit['id'],
                $hit['text'],
            ));
        }

        return self::SUCCESS;
    }
}
