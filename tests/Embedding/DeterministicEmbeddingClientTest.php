<?php

declare(strict_types=1);

namespace WickedByte\Tests\App\Embedding;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WickedByte\App\Embedding\DeterministicEmbeddingClient;

#[CoversClass(DeterministicEmbeddingClient::class)]
final class DeterministicEmbeddingClientTest extends TestCase
{
    #[Test]
    public function returnsUnitVector(): void
    {
        $client = new DeterministicEmbeddingClient();
        $vector = $client->fetch('Redis is a data structure database');

        $sumOfSquares = 0.0;
        foreach ($vector as $component) {
            $sumOfSquares += $component * $component;
        }

        self::assertEqualsWithDelta(1.0, $sumOfSquares, 0.0001, 'Vector should be normalized');
        self::assertCount(64, $vector);
    }

    #[Test]
    public function similarPhrasesProduceHighSimilarity(): void
    {
        $client = new DeterministicEmbeddingClient();
        $a = $client->fetch('Redis ships JSON and Vector Sets in core');
        $b = $client->fetch('Redis core now bundles JSON and Vector Sets');

        $cosine = self::cosine($a, $b);

        self::assertGreaterThan(0.5, $cosine, 'Overlapping vocabulary should land close together');
    }

    #[Test]
    public function unrelatedPhrasesProduceLowerSimilarity(): void
    {
        $client = new DeterministicEmbeddingClient();
        $related = self::cosine(
            $client->fetch('Redis ships JSON and Vector Sets'),
            $client->fetch('Redis JSON Vector Sets shipping'),
        );
        $unrelated = self::cosine(
            $client->fetch('Redis ships JSON and Vector Sets'),
            $client->fetch('Tacos al pastor served with corn tortillas'),
        );

        self::assertGreaterThan($unrelated, $related, 'Related phrases must score higher than unrelated ones');
    }

    #[Test]
    public function handlesEmptyInputWithoutDivideByZero(): void
    {
        $client = new DeterministicEmbeddingClient();
        $vector = $client->fetch('   ');

        self::assertCount(64, $vector);
        foreach ($vector as $component) {
            self::assertGreaterThan(0.0, $component, 'Empty input falls back to a uniform unit vector');
        }
    }

    /**
     * @param list<float> $a
     * @param list<float> $b
     */
    private static function cosine(array $a, array $b): float
    {
        $dot = 0.0;
        foreach ($a as $i => $component) {
            $dot += $component * $b[$i];
        }
        return $dot;
    }
}
