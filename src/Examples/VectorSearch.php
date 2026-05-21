<?php

declare(strict_types=1);

namespace WickedByte\App\Examples;

use Redis;
use WickedByte\App\Embedding\EmbeddingClientInterface;

/**
 * Tiny semantic search index backed by a Redis Vector Set.
 *
 * Each document is stored under a stable id with two pieces:
 *  - the embedding vector in the Vector Set itself (for VSIM search)
 *  - the original text as a JSON attribute via VSETATTR
 *
 * This is the shape of code Slide 41 demonstrates.
 */
final readonly class VectorSearch
{
    public function __construct(
        private Redis $redis,
        private EmbeddingClientInterface $embeddings,
        private string $key,
    ) {}

    /**
     * Index a document. Returns true if a new element was added.
     */
    public function index(string $id, string $text): bool
    {
        $vector = $this->embeddings->fetch($text);
        $added = $this->redis->vAdd($this->key, $vector, $id);
        $this->redis->vSetAttr($this->key, $id, json_encode(
            ['text' => $text],
            JSON_THROW_ON_ERROR,
        ));
        return (bool) $added;
    }

    /**
     * Return the top-N most similar documents to the given query.
     *
     * @return list<array{id: string, score: float, text: string}>
     */
    public function search(string $query, int $limit = 5): array
    {
        $vector = $this->embeddings->fetch($query);
        $hits = $this->redis->vSim($this->key, $vector, [
            'COUNT' => $limit,
            'WITHSCORES' => true,
        ]);

        if (!\is_array($hits)) {
            return [];
        }

        $results = [];
        foreach ($hits as $id => $score) {
            // phpredis 6.3 auto-decodes JSON attributes — accept either form.
            $attr = $this->redis->vGetAttr($this->key, (string) $id);
            if (\is_string($attr) && $attr !== '') {
                $attr = json_decode($attr, true);
            }
            $text = '';
            if (\is_array($attr) && isset($attr['text']) && \is_string($attr['text'])) {
                $text = $attr['text'];
            }

            $results[] = [
                'id' => (string) $id,
                'score' => \is_numeric($score) ? (float) $score : 0.0,
                'text' => $text,
            ];
        }

        return $results;
    }

    public function clear(): void
    {
        $this->redis->del($this->key);
    }
}
