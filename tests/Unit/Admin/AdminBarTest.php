<?php
// tests/Unit/Admin/AdminBarTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Admin\AdminBar;
use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\Plugin;
use PHPUnit\Framework\TestCase;

class AdminBarTest extends TestCase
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

    private function makePlugin(bool $flushEnabled = true): Plugin
    {
        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);
        $wpdb->shouldReceive('get_var')->andReturn(null);

        $plugin = Plugin::get_instance();
        $plugin->setConfigForTest(new CacheConfig(flushEnabled: $flushEnabled));
        return $plugin;
    }

    public function testAdminBarMenuDoesNothingWhenFlushDisabled(): void
    {
        $this->makePlugin(false);

        $bar     = \Mockery::mock(\WP_Admin_Bar::class);
        $bar->shouldReceive('add_menu')->never();

        $instance = new AdminBar();
        $instance->admin_bar_menu($bar);
        self::assertTrue(true);
    }

    public function testAdminBarMenuDoesNothingWithoutCapabilities(): void
    {
        $this->makePlugin(true);

        Functions\when('current_user_can')->justReturn(false);
        Functions\when('is_multisite')->justReturn(false);

        $bar     = \Mockery::mock(\WP_Admin_Bar::class);
        $bar->shouldReceive('add_menu')->never();

        $instance = new AdminBar();
        $instance->admin_bar_menu($bar);
        self::assertTrue(true);
    }

    public function testAdminBarMenuAddsMenuItemsWhenCanAll(): void
    {
        $this->makePlugin(true);

        Functions\when('current_user_can')->alias(function (string $cap): bool {
            return $cap === 'flush_cache_all';
        });
        Functions\when('is_multisite')->justReturn(false);
        Functions\when('is_admin')->justReturn(true);
        Functions\when('admin_url')->returnArg(1);
        Functions\when('wp_create_nonce')->justReturn('nonce123');
        Functions\when('__')->returnArg(1);

        $_SERVER['REQUEST_URI'] = '/';

        $bar = \Mockery::mock(\WP_Admin_Bar::class);
        $bar->shouldReceive('add_menu')->times(2); // root + flush all

        $instance = new AdminBar();
        $instance->admin_bar_menu($bar);
        self::assertTrue(true);
    }

    public function testAdminBarMenuAddsFlushThisWhenCanSingleAndNotAdmin(): void
    {
        $this->makePlugin(true);

        Functions\when('current_user_can')->alias(function (string $cap): bool {
            return $cap === 'flush_cache_single';
        });
        Functions\when('is_multisite')->justReturn(false);
        Functions\when('is_admin')->justReturn(false);
        Functions\when('admin_url')->returnArg(1);
        Functions\when('wp_create_nonce')->justReturn('nonce456');
        Functions\when('home_url')->justReturn('https://example.com/');
        Functions\when('apply_filters')->returnArg(2);
        Functions\when('esc_url')->returnArg(1);
        Functions\when('__')->returnArg(1);

        $_SERVER['REQUEST_URI'] = '/test/';

        $bar = \Mockery::mock(\WP_Admin_Bar::class);
        $bar->shouldReceive('add_menu')->times(2); // root + flush this

        $instance = new AdminBar();
        $instance->admin_bar_menu($bar);
        self::assertTrue(true);
    }

    public function testAdminBarMenuAddsNetworkLinkForNetworkAdmin(): void
    {
        $this->makePlugin(true);

        Functions\when('current_user_can')->alias(function (string $cap): bool {
            return in_array($cap, ['flush_cache_all', 'manage_network'], true);
        });
        Functions\when('is_multisite')->justReturn(true);
        Functions\when('is_admin')->justReturn(true);
        Functions\when('admin_url')->returnArg(1);
        Functions\when('network_admin_url')->returnArg(1);
        Functions\when('wp_create_nonce')->justReturn('nonce789');
        Functions\when('__')->returnArg(1);

        $_SERVER['REQUEST_URI'] = '/';

        $bar = \Mockery::mock(\WP_Admin_Bar::class);
        $bar->shouldReceive('add_menu')->times(3); // root + flush all + flush all sites

        $instance = new AdminBar();
        $instance->admin_bar_menu($bar);
        self::assertTrue(true);
    }
}
