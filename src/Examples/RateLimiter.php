<?php

declare(strict_types=1);

namespace WickedByte\App\Examples;

use Redis;

/**
 * Fixed-window rate limiter — the simplest of the abstract's named patterns.
 *
 * Keyed by `{prefix}:{actor}:{window}` so each new window naturally starts
 * fresh. INCR is the atomic primitive; the TTL is set on the first
 * increment so the key disappears when the window rolls over.
 *
 * Mirrors Slide 22.
 */
final readonly class RateLimiter
{
    public function __construct(
        private Redis $redis,
        private string $keyPrefix = 'ratelimit',
        private int $limit = 60,
        private int $windowSeconds = 60,
    ) {}

    /**
     * Try to consume one request for the given actor.
     *
     * @return array{allowed: bool, count: int, limit: int, retry_after: int}
     */
    public function consume(string $actor, int|null $now = null): array
    {
        $now ??= time();
        $windowStart = $now - ($now % $this->windowSeconds);
        $key = sprintf('%s:%s:%d', $this->keyPrefix, $actor, $windowStart);

        $rawCount = $this->redis->incr($key);
        // phpredis' stubs widen to `int|Redis|false` to cover MULTI mode;
        // outside a transaction this always returns an int.
        $count = \is_int($rawCount) ? $rawCount : 0;
        if ($count === 1) {
            $this->redis->expire($key, $this->windowSeconds);
        }

        $allowed = $count <= $this->limit;

        return [
            'allowed' => $allowed,
            'count' => $count,
            'limit' => $this->limit,
            'retry_after' => $allowed ? 0 : max(1, $windowStart + $this->windowSeconds - $now),
        ];
    }
}
