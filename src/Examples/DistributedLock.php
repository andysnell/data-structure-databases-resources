<?php

declare(strict_types=1);

namespace WickedByte\App\Examples;

use Redis;

/**
 * Single-instance distributed lock — SET NX EX with a unique token, and a
 * server-side Lua release that compares the token before deleting.
 *
 * Mirrors Slide 23. The token check is what stops a slow holder from
 * accidentally releasing a successor's lock after its TTL expired.
 *
 * Redlock for multi-instance setups is mentioned in the talk but not
 * implemented here — single-instance SET NX EX is what most applications
 * actually need.
 */
final class DistributedLock
{
    /**
     * Server-side Lua script: delete the key only if its current value
     * matches our holder token. Loaded once per Redis connection and
     * referenced via SHA so we don't ship the script body on every call.
     */
    private const string RELEASE_SCRIPT = <<<'LUA'
        if redis.call("get", KEYS[1]) == ARGV[1] then
            return redis.call("del", KEYS[1])
        else
            return 0
        end
        LUA;

    private string|null $releaseSha = null;

    public function __construct(
        private readonly Redis $redis,
        private readonly string $resource,
        private readonly int $ttlSeconds = 30,
    ) {}

    /**
     * Try to acquire the lock once. Returns the holder token on success, or
     * null if another holder already owns the lock.
     */
    public function acquire(): string|null
    {
        $token = bin2hex(random_bytes(16));
        $key = $this->key();

        $acquired = $this->redis->set($key, $token, ['NX', 'EX' => $this->ttlSeconds]);
        return $acquired === true ? $token : null;
    }

    /**
     * Release the lock if and only if the caller still owns it. Returns
     * true if the lock was held by this token and is now released.
     */
    public function release(string $token): bool
    {
        $sha = $this->ensureScriptLoaded();
        $result = $this->redis->evalSha($sha, [$this->key(), $token], 1);
        return $result === 1;
    }

    /**
     * Run $work while holding the lock. Returns the work's result on success,
     * or null if the lock could not be acquired. Always releases on exit.
     *
     * @template T
     * @param callable(): T $work
     * @return T|null
     */
    public function withLock(callable $work): mixed
    {
        $token = $this->acquire();
        if ($token === null) {
            return null;
        }

        try {
            return $work();
        } finally {
            $this->release($token);
        }
    }

    private function key(): string
    {
        return 'lock:' . $this->resource;
    }

    private function ensureScriptLoaded(): string
    {
        if ($this->releaseSha !== null) {
            return $this->releaseSha;
        }
        $sha = $this->redis->script('load', self::RELEASE_SCRIPT);
        if (!\is_string($sha)) {
            throw new \RuntimeException('Failed to load server-side release script.');
        }
        $this->releaseSha = $sha;
        return $sha;
    }
}
