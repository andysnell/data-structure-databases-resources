<?php

declare(strict_types=1);

namespace WickedByte\App\Embedding;

/**
 * Reproducible bag-of-words embedding for tests and demos.
 *
 * Each dimension of the output vector corresponds to one term in a fixed
 * vocabulary, scored by tf-idf-style presence weighting. Phrases that share
 * more vocabulary terms land closer in cosine space, which is enough to
 * exercise Vector Set similarity behavior without calling out to a real
 * embedding API.
 */
final class DeterministicEmbeddingClient implements EmbeddingClientInterface
{
    private const int DIM = 64;

    /**
     * @return list<float>
     */
    public function fetch(string $input): array
    {
        $vector = array_fill(0, self::DIM, 0.0);

        foreach ($this->tokens($input) as $token) {
            $position = $this->hashToDim($token);
            // Symmetric weighting: a term's presence nudges its dim positive
            // and a deterministic neighbor negative. Gives unrelated phrases
            // some spread in the vector space rather than collapsing toward
            // one axis.
            $vector[$position] += 1.0;
            $vector[($position + 17) % self::DIM] -= 0.3;
        }

        return self::normalize(array_values($vector));
    }

    /**
     * @return list<string>
     */
    private function tokens(string $input): array
    {
        $lowered = strtolower($input);
        $cleaned = preg_replace('/[^a-z0-9 ]+/', ' ', $lowered) ?? '';
        $words = preg_split('/\s+/', trim($cleaned)) ?: [];
        return array_values(array_filter($words, static fn(string $w): bool => $w !== ''));
    }

    private function hashToDim(string $token): int
    {
        $hash = crc32($token);
        return $hash % self::DIM;
    }

    /**
     * @param list<float> $vector
     * @return list<float>
     */
    private static function normalize(array $vector): array
    {
        $sumOfSquares = 0.0;
        foreach ($vector as $component) {
            $sumOfSquares += $component * $component;
        }

        if ($sumOfSquares === 0.0) {
            // Avoid divide-by-zero for an empty input — return a uniform
            // unit vector so the caller still gets a valid embedding.
            $uniform = 1.0 / sqrt(self::DIM);
            return array_fill(0, self::DIM, $uniform);
        }

        $magnitude = sqrt($sumOfSquares);
        return array_map(static fn(float $c): float => $c / $magnitude, $vector);
    }
}
