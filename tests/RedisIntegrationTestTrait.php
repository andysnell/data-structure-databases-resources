<?php

declare(strict_types=1);

namespace WickedByte\Tests\App;

use Redis;
use RedisException;

use function WickedByte\App\env_optional;

/**
 * Shared connection logic for integration tests that need a running
 * Redis container with Vector Set support (Redis 8+).
 *
 * If the container isn't reachable, tests using this trait call
 * `markTestSkipped` rather than failing — so `make ci` stays green on
 * machines where compose hasn't been brought up.
 */
trait RedisIntegrationTestTrait
{
    private Redis|null $redis = null;

    protected function redisOrSkip(): Redis
    {
        if ($this->redis instanceof Redis) {
            return $this->redis;
        }

        $host = env_optional('REDIS_HOST', 'redis');
        $port = (int) env_optional('REDIS_PORT', '6379');

        try {
            $client = new Redis();
            $client->connect($host, $port, 1.5);
            $client->ping();
        } catch (RedisException $e) {
            self::markTestSkipped(sprintf('Redis at %s:%d unavailable: %s', $host, $port, $e->getMessage()));
        }

        // Verify the server supports Vector Sets (Redis 8+).
        $info = $client->info('server');
        $version = '0';
        if (\is_array($info) && isset($info['redis_version']) && \is_string($info['redis_version'])) {
            $version = $info['redis_version'];
        }
        if (version_compare($version, '8.0.0', '<')) {
            self::markTestSkipped(sprintf('Server at %s:%d is Redis %s; need 8.0+ for Vector Sets.', $host, $port, $version));
        }

        $this->redis = $client;
        return $client;
    }
}
