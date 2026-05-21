<?php

declare(strict_types=1);

namespace WickedByte\Tests\App\Examples;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WickedByte\App\Embedding\DeterministicEmbeddingClient;
use WickedByte\App\Examples\SemanticCache;
use WickedByte\Tests\App\RedisIntegrationTestTrait;

#[CoversClass(SemanticCache::class)]
final class SemanticCacheTest extends TestCase
{
    use RedisIntegrationTestTrait;

    #[Test]
    public function firstCallMissesAndPopulatesCache(): void
    {
        $cache = $this->buildCache();
        $cache->clear();

        $callCount = 0;
        $cache = $this->buildCache(
            responder: function (string $prompt) use (&$callCount): string {
                ++$callCount;
                return 'canonical-answer:' . $prompt;
            },
        );
        $cache->clear();

        $answer = $cache->ask('Redis ships JSON and Vector Sets in core');

        self::assertStringStartsWith('canonical-answer:', $answer);
        self::assertSame(1, $callCount, 'Responder should be invoked exactly once on a miss');
        self::assertSame(0, $cache->hits);
        self::assertSame(1, $cache->misses);

        $cache->clear();
    }

    #[Test]
    public function semanticallySimilarPromptHitsCache(): void
    {
        $callCount = 0;
        $cache = $this->buildCache(
            responder: function (string $prompt) use (&$callCount): string {
                ++$callCount;
                return sprintf('answer-%d:%s', $callCount, $prompt);
            },
            threshold: 0.70,
        );
        $cache->clear();

        $first = $cache->ask('Redis ships JSON and Vector Sets in core');
        $second = $cache->ask('Redis core now bundles JSON and Vector Sets');

        self::assertSame(1, $callCount, 'Similar prompt must not trigger a second LLM call');
        self::assertSame($first, $second, 'Cached answer must be returned for the similar prompt');
        self::assertSame(1, $cache->hits);
        self::assertSame(1, $cache->misses);

        $cache->clear();
    }

    #[Test]
    public function unrelatedPromptMissesAgain(): void
    {
        $callCount = 0;
        $cache = $this->buildCache(
            responder: static function (string $_prompt) use (&$callCount): string {
                ++$callCount;
                return 'answer-' . $callCount;
            },
            threshold: 0.70,
        );
        $cache->clear();

        $cache->ask('Redis ships JSON and Vector Sets');
        $cache->ask('How do I brew espresso with finely ground coffee beans?');

        self::assertSame(2, $callCount, 'Unrelated prompts must each trigger their own responder call');
        self::assertSame(0, $cache->hits);
        self::assertSame(2, $cache->misses);

        $cache->clear();
    }

    /**
     * @param ?callable(string): string $responder
     */
    private function buildCache(callable|null $responder = null, float $threshold = 0.9): SemanticCache
    {
        $responder ??= static fn(string $p): string => 'answer:' . $p;

        return new SemanticCache(
            redis: $this->redisOrSkip(),
            embeddings: new DeterministicEmbeddingClient(),
            responder: $responder(...),
            key: 'test:semantic-cache:' . bin2hex(random_bytes(4)),
            threshold: $threshold,
        );
    }
}
