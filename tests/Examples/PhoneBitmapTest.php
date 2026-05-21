<?php

declare(strict_types=1);

namespace WickedByte\Tests\App\Examples;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WickedByte\App\Examples\PhoneBitmap;
use WickedByte\Tests\App\RedisIntegrationTestTrait;

#[CoversClass(PhoneBitmap::class)]
final class PhoneBitmapTest extends TestCase
{
    use RedisIntegrationTestTrait;

    #[Test]
    public function addAndCheckMembership(): void
    {
        $prefix = 'test:dnc:' . bin2hex(random_bytes(4));
        $bitmap = new PhoneBitmap($this->redisOrSkip(), $prefix);

        $bitmap->add('512-555-0042');

        self::assertTrue($bitmap->isListed('5125550042'));
        self::assertFalse($bitmap->isListed('5125550043'));

        $bitmap->clearPrefix('512555');
    }

    #[Test]
    public function bucketsHashByFirstSixDigits(): void
    {
        $prefix = 'test:dnc:' . bin2hex(random_bytes(4));
        $bitmap = new PhoneBitmap($this->redisOrSkip(), $prefix);

        $bitmap->add('5125550042');
        $bitmap->add('5125550043');
        $bitmap->add('2125550100');

        // Same prefix bucket holds both Austin numbers.
        self::assertSame(2, $bitmap->countInPrefix('512555'));
        // Different prefix bucket isolates the New York number.
        self::assertSame(1, $bitmap->countInPrefix('212555'));

        $bitmap->clearPrefix('512555');
        $bitmap->clearPrefix('212555');
    }

    #[Test]
    public function removeFlipsTheBit(): void
    {
        $prefix = 'test:dnc:' . bin2hex(random_bytes(4));
        $bitmap = new PhoneBitmap($this->redisOrSkip(), $prefix);

        $bitmap->add('5125550042');
        self::assertTrue($bitmap->isListed('5125550042'));
        $bitmap->remove('5125550042');
        self::assertFalse($bitmap->isListed('5125550042'));

        $bitmap->clearPrefix('512555');
    }

    #[Test]
    public function rejectsInvalidPhoneNumbers(): void
    {
        $bitmap = new PhoneBitmap($this->redisOrSkip(), 'test:dnc:invalid');

        $this->expectException(InvalidArgumentException::class);
        $bitmap->add('555');
    }
}
