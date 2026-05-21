<?php

declare(strict_types=1);

namespace WickedByte\App;

use Redis;
use RuntimeException;

/**
 * Resolve a required environment variable.
 *
 * Used by command bootstrappers and integration tests to surface missing
 * configuration as a clear, single-line error rather than failing somewhere
 * deeper in the stack.
 */
function env(string $name): string
{
    $value = \getenv($name);
    if (!\is_string($value) || $value === '') {
        throw new RuntimeException("Required environment variable {$name} is not set.");
    }
    return $value;
}

/**
 * Resolve an optional environment variable with a default.
 */
function env_optional(string $name, string $default): string
{
    $value = \getenv($name);
    if (!\is_string($value) || $value === '') {
        return $default;
    }
    return $value;
}

/**
 * Open a phpredis connection to the named service.
 *
 * The compose file exposes redis, valkey, dragonfly, and garnet — all on
 * port 6379 inside the network. Callers usually want $service='redis' so
 * Vector Sets, JSON, and the rest of the Redis 8 core types are available.
 */
function redis_connect(string $service = 'redis', int $port = 6379, float $timeout = 1.5): Redis
{
    $client = new Redis();
    $client->connect($service, $port, $timeout);
    return $client;
}
