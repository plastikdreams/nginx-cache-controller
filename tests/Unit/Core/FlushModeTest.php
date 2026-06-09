<?php
// tests/Unit/Core/FlushModeTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use NginxCacheController\Core\FlushMode;
use PHPUnit\Framework\TestCase;

class FlushModeTest extends TestCase
{
    public function testFromValidOption(): void
    {
        self::assertSame(FlushMode::None,   FlushMode::fromOption('none'));
        self::assertSame(FlushMode::Single, FlushMode::fromOption('single'));
        self::assertSame(FlushMode::Almost, FlushMode::fromOption('almost'));
        self::assertSame(FlushMode::All,    FlushMode::fromOption('all'));
    }

    public function testFromInvalidOptionReturnsNone(): void
    {
        self::assertSame(FlushMode::None, FlushMode::fromOption('invalid'));
        self::assertSame(FlushMode::None, FlushMode::fromOption(''));
    }

    public function testValueReturnsBackingString(): void
    {
        self::assertSame('almost', FlushMode::Almost->value);
    }
}
