<?php

declare(strict_types=1);

namespace WickedByte\App\Examples;

use InvalidArgumentException;
use Redis;

/**
 * The Do Not Call list as Slide 26 tells it.
 *
 * Phone numbers are split: the first six digits become a key suffix (the
 * bucket), and the last four digits become a bit offset inside the bucket
 * (0–9999). One bit per number, organized so the working-set memory stays
 * proportional to the number of populated buckets — not to the address
 * space.
 *
 * SETBIT and GETBIT are O(1). BITCOUNT over a bucket gives you "how many
 * numbers in this prefix are listed" without scanning the keyspace.
 */
final readonly class PhoneBitmap
{
    public function __construct(
        private Redis $redis,
        private string $keyPrefix = 'dnc',
    ) {}

    public function add(string $phoneNumber): void
    {
        [$prefix, $suffix] = $this->split($phoneNumber);
        $this->redis->setBit($this->bucketKey($prefix), $suffix, true);
    }

    public function remove(string $phoneNumber): void
    {
        [$prefix, $suffix] = $this->split($phoneNumber);
        $this->redis->setBit($this->bucketKey($prefix), $suffix, false);
    }

    public function isListed(string $phoneNumber): bool
    {
        [$prefix, $suffix] = $this->split($phoneNumber);
        return $this->redis->getBit($this->bucketKey($prefix), $suffix) === 1;
    }

    /**
     * Count of listed numbers within a given six-digit prefix bucket.
     */
    public function countInPrefix(string $sixDigitPrefix): int
    {
        if (preg_match('/^\d{6}$/', $sixDigitPrefix) !== 1) {
            throw new InvalidArgumentException('Prefix must be exactly 6 digits, got: ' . $sixDigitPrefix);
        }
        $count = $this->redis->bitCount($this->bucketKey($sixDigitPrefix));
        return \is_int($count) ? $count : 0;
    }

    public function clearPrefix(string $sixDigitPrefix): void
    {
        $this->redis->del($this->bucketKey($sixDigitPrefix));
    }

    /**
     * @return array{string, int} [six-digit prefix, four-digit suffix as int]
     */
    private function split(string $phoneNumber): array
    {
        $digits = preg_replace('/\D+/', '', $phoneNumber) ?? '';
        if (\strlen($digits) !== 10) {
            throw new InvalidArgumentException('Expected a 10-digit phone number, got: ' . $phoneNumber);
        }
        return [substr($digits, 0, 6), (int) substr($digits, 6, 4)];
    }

    private function bucketKey(string $prefix): string
    {
        return sprintf('%s:%s', $this->keyPrefix, $prefix);
    }
}
