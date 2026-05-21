<?php

declare(strict_types=1);

namespace WickedByte\App\Embedding;

interface EmbeddingClientInterface
{
    /**
     * Produce a vector embedding for the given input string.
     *
     * @return list<float>
     */
    public function fetch(string $input): array;
}
