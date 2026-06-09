<?php
// tests/Unit/Multisite/SiteConfigTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Multisite;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;
use NginxCacheController\Multisite\SiteConfig;
use PHPUnit\Framework\TestCase;

class SiteConfigTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testResolveReturnsCacheConfig(): void
    {
        Functions\when('get_option')->justReturn(false);
        Functions\when('get_site_option')->justReturn(false);
        Functions\when('defined')->justReturn(false);
        Functions\when('file_exists')->justReturn(false);

        $config = SiteConfig::resolve();

        self::assertInstanceOf(CacheConfig::class, $config);
    }

    public function testResolveUsesNetworkCacheDir(): void
    {
        Functions\when('get_option')->justReturn(false);
        Functions\when('get_site_option')
            ->alias(function (string $key, mixed $default = false): mixed {
                return match ($key) {
                    'nginxchampuru-network-cache_dir'    => '/mnt/nginx-cache',
                    'nginxchampuru-network-cache_levels' => '1:2',
                    default                              => $default,
                };
            });
        Functions\when('defined')->justReturn(false);
        Functions\when('file_exists')->justReturn(false);

        $config = SiteConfig::resolve();

        self::assertSame('/mnt/nginx-cache', $config->cacheDir);
    }

    public function testResolveSiteFlushEnabledOverridesDefault(): void
    {
        Functions\when('get_option')
            ->alias(function (string $key, mixed $default = false): mixed {
                return match ($key) {
                    'nginxchampuru-enable_flush' => 1,
                    'nginxchampuru-publish'      => 'all',
                    default                      => $default,
                };
            });
        Functions\when('get_site_option')->justReturn(false);
        Functions\when('defined')->justReturn(false);
        Functions\when('file_exists')->justReturn(false);

        $config = SiteConfig::resolve();

        self::assertTrue($config->flushEnabled);
        self::assertSame(FlushMode::All, $config->publishMode);
    }
}
