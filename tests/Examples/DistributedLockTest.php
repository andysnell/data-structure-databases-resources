<?php

declare(strict_types=1);

namespace WickedByte\Tests\App\Examples;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WickedByte\App\Examples\DistributedLock;
use WickedByte\Tests\App\RedisIntegrationTestTrait;

#[CoversClass(DistributedLock::class)]
final class DistributedLockTest extends TestCase
{
    use RedisIntegrationTestTrait;

    #[Test]
    public function singleAcquirerGetsTheLock(): void
    {
        $resource = 'test:lock:' . bin2hex(random_bytes(4));
        $lock = new DistributedLock($this->redisOrSkip(), $resource);

        $token = $lock->acquire();

        self::assertIsString($token);
        self::assertNotSame('', $token);
        self::assertTrue($lock->release($token));
    }

    #[Test]
    public function secondAcquirerIsBlockedUntilReleased(): void
    {
        $resource = 'test:lock:' . bin2hex(random_bytes(4));
        $redis = $this->redisOrSkip();
        $lockA = new DistributedLock($redis, $resource);
        $lockB = new DistributedLock($redis, $resource);

        $tokenA = $lockA->acquire();
        self::assertIsString($tokenA);

        $tokenB = $lockB->acquire();
        self::assertNull($tokenB, 'Second acquirer must not get the lock while it is held');

        self::assertTrue($lockA->release($tokenA));

        $tokenB = $lockB->acquire();
        self::assertIsString($tokenB, 'Second acquirer should succeed after the first releases');
        $lockB->release($tokenB);
    }

    #[Test]
    public function releaseRequiresMatchingToken(): void
    {
        $resource = 'test:lock:' . bin2hex(random_bytes(4));
        $lock = new DistributedLock($this->redisOrSkip(), $resource);

        $token = $lock->acquire();
        self::assertIsString($token);

        self::assertFalse(
            $lock->release('not-the-real-token'),
            'Release must reject an unknown token (prevents accidental releases of a successor lock).',
        );

        // The real holder can still release.
        self::assertTrue($lock->release($token));
    }

    #[Test]
    public function withLockRunsWorkAndAlwaysReleases(): void
    {
        $resource = 'test:lock:' . bin2hex(random_bytes(4));
        $lock = new DistributedLock($this->redisOrSkip(), $resource);

        $result = $lock->withLock(static fn(): string => 'work-done');
        self::assertSame('work-done', $result);

        // After withLock returns, a fresh acquire must succeed.
        $token = $lock->acquire();
        self::assertIsString($token);
        $lock->release($token);
    }
}
