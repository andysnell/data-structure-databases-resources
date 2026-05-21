<?php

declare(strict_types=1);

namespace WickedByte\Tests\App\Examples;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WickedByte\App\Embedding\DeterministicEmbeddingClient;
use WickedByte\App\Examples\VectorSearch;
use WickedByte\Tests\App\RedisIntegrationTestTrait;

#[CoversClass(VectorSearch::class)]
final class VectorSearchTest extends TestCase
{
    use RedisIntegrationTestTrait;

    #[Test]
    public function indexesAndRetrievesByMeaning(): void
    {
        $redis = $this->redisOrSkip();
        $search = new VectorSearch(
            $redis,
            new DeterministicEmbeddingClient(),
            'test:vector-search:' . bin2hex(random_bytes(4)),
        );
        $search->clear();

        $search->index('redis', 'Redis ships JSON and Vector Sets in core');
        $search->index('php', 'PHP 8.5 added typed properties');
        $search->index('food', 'Tacos served with cilantro and onion');

        $results = $search->search('Redis JSON Vector Sets core release', limit: 1);

        self::assertNotEmpty($results, 'Expected at least one similarity hit');
        self::assertSame('redis', $results[0]['id'], 'Closest match should be the Redis doc');
        self::assertNotSame('', $results[0]['text'], 'Stored attribute text should round-trip');

        $search->clear();
    }

    #[Test]
    public function returnsResultsRankedByScore(): void
    {
        $redis = $this->redisOrSkip();
        $search = new VectorSearch(
            $redis,
            new DeterministicEmbeddingClient(),
            'test:vector-search:' . bin2hex(random_bytes(4)),
        );
        $search->clear();

        $search->index('a', 'Redis Vector Sets are part of Redis 8 core');
        $search->index('b', 'Redis 8 ships Vector Sets and JSON');
        $search->index('c', 'A completely unrelated phrase about espresso brewing');

        $results = $search->search('Redis Vector Sets in Redis 8', limit: 3);

        self::assertCount(3, $results);
        $counter = count($results);
        for ($i = 1; $i < $counter; ++$i) {
            self::assertLessThanOrEqual(
                $results[$i - 1]['score'],
                $results[$i]['score'],
                'Results must be sorted by descending similarity score',
            );
        }
        self::assertContains($results[0]['id'], ['a', 'b'], 'Top hit should be one of the on-topic docs');

        $search->clear();
    }
}
