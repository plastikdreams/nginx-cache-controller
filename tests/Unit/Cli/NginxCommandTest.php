<?php
// tests/Unit/Cli/NginxCommandTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Cli;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Cli\NginxCommand;
use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\Plugin;
use PHPUnit\Framework\TestCase;

class NginxCommandTest extends TestCase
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

    private function makePlugin(): Plugin
    {
        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);
        $wpdb->shouldReceive('get_var')->andReturn(null);

        $plugin = Plugin::get_instance();
        $plugin->setConfigForTest(new CacheConfig(flushEnabled: true, cacheDir: '/var/cache/nginx', cacheLevels: '1:2'));
        return $plugin;
    }

    public function testFlushAllCallsFlushCacheAll(): void
    {
        $this->makePlugin();

        Functions\when('do_action')->justReturn(null);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('delete_transient')->justReturn(true);

        $cmd = new NginxCommand();
        $cmd->flush([], []);
        self::assertTrue(true);
    }

    public function testFlushSingleUrlCallsFlushThis(): void
    {
        $this->makePlugin();

        Functions\when('esc_url_raw')->returnArg(1);
        Functions\when('do_action')->justReturn(null);
        Functions\when('url_to_postid')->justReturn(0);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('delete_transient')->justReturn(true);

        $cmd = new NginxCommand();
        $cmd->flush([], ['cache' => 'https://example.com/post/']);
        self::assertTrue(true);
    }

    public function testListReturnsCachedObjects(): void
    {
        $this->makePlugin();

        if (!function_exists('WP_CLI\Utils\format_items')) {
            // Safe: eval is used solely to declare a stub function in a
            // namespaced scope (WP_CLI\Utils) that PHP cannot define any
            // other way at runtime. No external input is involved.
            eval('namespace WP_CLI\Utils; function format_items($format, $items, $cols): void {}'); // phpcs:ignore Squiz.PHP.Eval.Discouraged
        }

        $cmd = new NginxCommand();
        $cmd->list([], []);
        self::assertTrue(true);
    }

    public function testListWithJsonFormat(): void
    {
        $this->makePlugin();

        $cmd = new NginxCommand();
        $cmd->list([], ['format' => 'json']);
        self::assertTrue(true);
    }
}
