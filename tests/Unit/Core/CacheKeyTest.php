<?php
// tests/Unit/Core/CacheKeyTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\CacheKey;
use PHPUnit\Framework\TestCase;

class CacheKeyTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testGenerateReturnsMd5OfUrl(): void
    {
        Functions\when('has_filter')->justReturn(false);

        $url = 'https://example.com/';
        self::assertSame(md5($url), CacheKey::generate($url));
    }

    public function testGenerateAppliesFilter(): void
    {
        Functions\when('has_filter')->justReturn(true);
        Functions\when('apply_filters')->justReturn('custom-key');

        self::assertSame('custom-key', CacheKey::generate('https://example.com/'));
    }
}
