<?php

declare(strict_types=1);

namespace WickedByte\Tests\App\Examples;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WickedByte\App\Examples\RateLimiter;
use WickedByte\Tests\App\RedisIntegrationTestTrait;

#[CoversClass(RateLimiter::class)]
final class RateLimiterTest extends TestCase
{
    use RedisIntegrationTestTrait;

    #[Test]
    public function allowsUpToLimitThenRejects(): void
    {
        $limiter = new RateLimiter(
            $this->redisOrSkip(),
            keyPrefix: 'test:ratelimit:' . bin2hex(random_bytes(4)),
            limit: 3,
            windowSeconds: 60,
        );

        $actor = 'user:42';
        $now = 1_715_000_000;

        $first = $limiter->consume($actor, $now);
        $second = $limiter->consume($actor, $now);
        $third = $limiter->consume($actor, $now);
        $fourth = $limiter->consume($actor, $now);

        self::assertTrue($first['allowed']);
        self::assertTrue($second['allowed']);
        self::assertTrue($third['allowed']);
        self::assertFalse($fourth['allowed'], 'Fourth request inside the window must be rejected');

        self::assertSame(1, $first['count']);
        self::assertSame(4, $fourth['count']);
        self::assertGreaterThan(0, $fourth['retry_after']);
    }

    #[Test]
    public function newWindowResetsCounter(): void
    {
        $limiter = new RateLimiter(
            $this->redisOrSkip(),
            keyPrefix: 'test:ratelimit:' . bin2hex(random_bytes(4)),
            limit: 2,
            windowSeconds: 60,
        );

        $actor = 'user:7';

        // First window
        $limiter->consume($actor, 1_715_000_000);
        $limiter->consume($actor, 1_715_000_010);

        $rejected = $limiter->consume($actor, 1_715_000_020);
        self::assertFalse($rejected['allowed']);

        // Next window — fresh counter
        $allowedAgain = $limiter->consume($actor, 1_715_000_065);
        self::assertTrue($allowedAgain['allowed']);
        self::assertSame(1, $allowedAgain['count']);
    }

    #[Test]
    public function differentActorsHaveIndependentCounters(): void
    {
        $limiter = new RateLimiter(
            $this->redisOrSkip(),
            keyPrefix: 'test:ratelimit:' . bin2hex(random_bytes(4)),
            limit: 1,
            windowSeconds: 60,
        );

        self::assertTrue($limiter->consume('alice', 1_715_000_000)['allowed']);
        self::assertTrue($limiter->consume('bob', 1_715_000_000)['allowed']);

        self::assertFalse($limiter->consume('alice', 1_715_000_000)['allowed']);
        self::assertFalse($limiter->consume('bob', 1_715_000_000)['allowed']);
    }
}
