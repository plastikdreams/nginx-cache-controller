<?php
// tests/Unit/Core/CacheConfigTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;
use PHPUnit\Framework\TestCase;

class CacheConfigTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $config = new CacheConfig();

        self::assertSame('/var/cache/nginx', $config->cacheDir);
        self::assertSame('1:2', $config->cacheLevels);
        self::assertSame(FlushMode::Almost, $config->publishMode);
        self::assertSame(FlushMode::Single, $config->commentMode);
        self::assertFalse($config->flushEnabled);
        self::assertFalse($config->addLastModified);
        self::assertSame([], $config->expires);
    }

    public function testWithExpiresReturnsNewInstance(): void
    {
        $original = new CacheConfig();
        $updated  = $original->withExpires(['is_home' => 3600]);

        self::assertNotSame($original, $updated);
        self::assertSame([], $original->expires);
        self::assertSame(['is_home' => 3600], $updated->expires);
        self::assertSame($original->cacheDir, $updated->cacheDir);
    }

    public function testMaxExpire(): void
    {
        $config = new CacheConfig(expires: ['is_home' => 3600, 'is_singular' => 86400]);
        self::assertSame(86400, $config->maxExpire());
    }

    public function testMaxExpireWithNoExpiresReturnsDefault(): void
    {
        $config = new CacheConfig();
        self::assertSame(86400, $config->maxExpire());
    }
}
