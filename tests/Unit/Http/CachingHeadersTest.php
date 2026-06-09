<?php
// tests/Unit/Http/CachingHeadersTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Http;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\Plugin;
use NginxCacheController\Http\CachingHeaders;
use PHPUnit\Framework\TestCase;

class CachingHeadersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Plugin::resetInstanceForTest();
    }

    protected function tearDown(): void
    {
        \Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function testNocacheHeadersAddsXAccelExpires(): void
    {
        $headers  = ['Cache-Control' => 'no-store'];
        $instance = new CachingHeaders();

        Functions\when('apply_filters')->returnArg(2);

        $result = $instance->nocache_headers($headers);

        self::assertArrayHasKey('X-Accel-Expires', $result);
        self::assertSame(0, $result['X-Accel-Expires']);
    }

    public function testNonceLifeIsExtendedWhenCacheIsLonger(): void
    {
        Functions\when('get_option')->justReturn(['is_home' => 7200]);

        $instance = new CachingHeaders();
        $result   = $instance->nonce_life(3600);

        self::assertSame(7200, $result);
    }

    public function testNonceLifeIsNotReducedBelowOriginal(): void
    {
        Functions\when('get_option')->justReturn(['is_home' => 600]);

        $instance = new CachingHeaders();
        $result   = $instance->nonce_life(3600);

        self::assertSame(3600, $result);
    }
}
