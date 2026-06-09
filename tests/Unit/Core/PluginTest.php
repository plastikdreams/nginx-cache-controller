<?php
// tests/Unit/Core/PluginTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;
use NginxCacheController\Core\Plugin;
use PHPUnit\Framework\TestCase;

class PluginTest extends TestCase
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

    public function testGetInstanceReturnsSameObject(): void
    {
        // Need wpdb global for get_instance
        global $wpdb;
        $wpdb = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $a = Plugin::get_instance();
        $b = Plugin::get_instance();
        self::assertSame($a, $b);
    }

    public function testGetExpireReturnsConfiguredValue(): void
    {
        global $wpdb;
        $wpdb = \Mockery::mock();
        $wpdb->prefix = 'wp_';

        Functions\when('is_home')->justReturn(true);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_feed')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = Plugin::get_instance();
        // CacheConfig を直接注入してテスト
        $config = new CacheConfig(expires: ['is_home' => 1800]);
        $plugin->setConfigForTest($config);

        self::assertSame(1800, $plugin->get_expire());
    }

    public function testGetCacheKeyReturnsMd5(): void
    {
        global $wpdb;
        $wpdb = \Mockery::mock();
        $wpdb->prefix = 'wp_';

        Functions\when('has_filter')->justReturn(false);

        $plugin = Plugin::get_instance();
        self::assertSame(md5('https://example.com/'), $plugin->get_cache_key('https://example.com/'));
    }

    public function testGetFlushMethodReturnsString(): void
    {
        global $wpdb;
        $wpdb = \Mockery::mock();
        $wpdb->prefix = 'wp_';

        $plugin = Plugin::get_instance();
        $config = new CacheConfig(publishMode: FlushMode::All);
        $plugin->setConfigForTest($config);

        self::assertSame('all', $plugin->get_flush_method('publish'));
        self::assertSame('single', $plugin->get_flush_method('comment'));
        self::assertSame('none', $plugin->get_flush_method('other'));
    }
}
