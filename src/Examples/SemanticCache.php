<?php

declare(strict_types=1);

namespace WickedByte\App\Examples;

use Closure;
use Redis;
use WickedByte\App\Embedding\EmbeddingClientInterface;

/**
 * Semantic response cache backed by a Redis Vector Set.
 *
 * On `ask()`:
 *  - Embed the prompt.
 *  - VSIM against the cache. If the closest entry's similarity is above the
 *    configured threshold, return its stored response (cache hit).
 *  - Otherwise call the responder, persist the new prompt+response, and
 *    return the fresh answer (cache miss).
 *
 * The responder is injected as a closure so the same class is used in
 * production (with an HTTP LLM call) and in tests (with a deterministic
 * stub). Mirrors Slide 43.
 */
final class SemanticCache
{
    public int $hits = 0;

    public int $misses = 0;

    /**
     * @param Closure(string): string $responder
     */
    public function __construct(private readonly Redis $redis, private readonly EmbeddingClientInterface $embeddings, private readonly Closure $responder, private readonly string $key = 'cache:llm', private readonly float $threshold = 0.9) {}

    public function ask(string $prompt): string
    {
        $vector = $this->embeddings->fetch($prompt);

        $hits = $this->redis->vSim($this->key, $vector, [
            'COUNT' => 1,
            'WITHSCORES' => true,
        ]);

        if (\is_array($hits) && $hits !== []) {
            $id = (string) array_key_first($hits);
            $rawScore = $hits[$id];
            $score = \is_numeric($rawScore) ? (float) $rawScore : 0.0;

            if ($score >= $this->threshold) {
                // phpredis 6.3 auto-decodes JSON attributes — accept either form.
                $attr = $this->redis->vGetAttr($this->key, $id);
                if (\is_string($attr) && $attr !== '') {
                    $attr = json_decode($attr, true);
                }
                if (\is_array($attr) && isset($attr['response']) && \is_string($attr['response'])) {
                    ++$this->hits;
                    return $attr['response'];
                }
            }
        }

        ++$this->misses;
        $response = ($this->responder)($prompt);

        $id = 'q:' . hash('xxh3', $prompt);
        $this->redis->vAdd($this->key, $vector, $id);
        $this->redis->vSetAttr($this->key, $id, json_encode(
            ['prompt' => $prompt, 'response' => $response],
            JSON_THROW_ON_ERROR,
        ));

        return $response;
    }

    public function clear(): void
    {
        $this->redis->del($this->key);
        $this->hits = 0;
        $this->misses = 0;
    }
}
