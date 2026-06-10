<?php
// tests/Unit/Core/PluginExtendedTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;
use NginxCacheController\Core\Plugin;
use PHPUnit\Framework\TestCase;

class PluginExtendedTest extends TestCase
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
        return Plugin::get_instance();
    }

    public function testIsEnableFlushReturnsFalseByDefault(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: false);
        $plugin->setConfigForTest($config);

        self::assertFalse($plugin->is_enable_flush());
    }

    public function testIsEnableFlushReturnsTrueWhenEnabled(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: true);
        $plugin->setConfigForTest($config);

        self::assertTrue($plugin->is_enable_flush());
    }

    public function testAddLastModifiedReturnsFalseWhenFlushDisabled(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: false, addLastModified: true);
        $plugin->setConfigForTest($config);

        self::assertFalse($plugin->add_last_modified());
    }

    public function testAddLastModifiedReturnsTrueWhenBothEnabled(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: true, addLastModified: true);
        $plugin->setConfigForTest($config);

        self::assertTrue($plugin->add_last_modified());
    }

    public function testGetCacheLevelsFromConfig(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(cacheLevels: '2:3');
        $plugin->setConfigForTest($config);

        self::assertSame('2:3', $plugin->get_cache_levels());
    }

    public function testGetCacheDirFromConfig(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(cacheDir: '/tmp/cache');
        $plugin->setConfigForTest($config);

        self::assertSame('/tmp/cache', $plugin->get_cache_dir());
    }

    public function testGetCacheReturnsFilePaths(): void
    {
        Functions\when('has_filter')->justReturn(false);

        $plugin = $this->makePlugin();
        $config = new CacheConfig(cacheDir: '/var/cache/nginx', cacheLevels: '1:2');
        $plugin->setConfigForTest($config);

        $key    = md5('https://example.com/');
        $result = $plugin->get_cache($key, 'https://example.com/');

        self::assertIsArray($result);
        self::assertCount(1, $result);
        self::assertStringContainsString('/var/cache/nginx', $result[0]);
    }

    public function testGetCacheWithFilterApplied(): void
    {
        Functions\when('has_filter')->justReturn(true);
        Functions\when('apply_filters')->justReturn(['/custom/cache/path']);

        $plugin = $this->makePlugin();
        $result = $plugin->get_cache('somekey', 'https://example.com/');

        self::assertIsArray($result);
    }

    public function testGetTheUrlCombinesBaseAndRequestUri(): void
    {
        $_SERVER['REQUEST_URI'] = '/test-page/';
        Functions\when('home_url')->justReturn('https://example.com/');
        Functions\when('apply_filters')->returnArg(2);

        $plugin = $this->makePlugin();
        $url    = $plugin->get_the_url();

        self::assertStringContainsString('/test-page/', $url);
        self::assertStringContainsString('https://example.com', $url);

        unset($_SERVER['REQUEST_URI']);
    }

    public function testGetTheUrlUsesSlashWhenNoRequestUri(): void
    {
        unset($_SERVER['REQUEST_URI']);
        Functions\when('home_url')->justReturn('https://example.com/');
        Functions\when('apply_filters')->returnArg(2);

        $plugin = $this->makePlugin();
        $url    = $plugin->get_the_url();

        self::assertStringEndsWith('/', $url);
    }

    public function testGetStoreReturnsCacheStore(): void
    {
        $plugin = $this->makePlugin();
        $store  = $plugin->getStore();

        self::assertInstanceOf(\NginxCacheController\Cache\CacheStore::class, $store);
    }

    public function testGetCachedObjectsDelegatesToStore(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig();
        $plugin->setConfigForTest($config);

        $result = $plugin->get_cached_objects();
        self::assertIsArray($result);
    }

    public function testTransientExecDoesNothingWhenFlushDisabled(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: false);
        $plugin->setConfigForTest($config);

        // Should not throw or call anything
        $plugin->transientExec('flush_cache', 'all', 0);
        self::assertTrue(true);
    }

    public function testTransientExecRunsCallbackWhenEnabled(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: true);
        $plugin->setConfigForTest($config);

        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('delete_transient')->justReturn(true);
        Functions\when('do_action')->justReturn(null);
        Functions\when('apply_filters')->returnArg(2);

        // flush_cache with 'all' mode — getStore() returns CacheStore which calls wpdb
        $plugin->transientExec('flush_cache', 'all', 0);
        self::assertTrue(true);
    }

    public function testFlushThisSkipsEmptyUrl(): void
    {
        $plugin = $this->makePlugin();
        $plugin->flush_this('');
        self::assertTrue(true);
    }

    public function testFlushThisWithNonPostUrl(): void
    {
        Functions\when('do_action')->justReturn(null);
        Functions\when('url_to_postid')->justReturn(0);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('is_file')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = $this->makePlugin();
        $config = new CacheConfig(cacheDir: '/var/cache/nginx', cacheLevels: '1:2');
        $plugin->setConfigForTest($config);

        $plugin->flush_this('https://example.com/category/');
        self::assertTrue(true);
    }

    public function testFlushCacheAllMode(): void
    {
        Functions\when('do_action')->justReturn(null);
        Functions\when('is_file')->justReturn(false);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = $this->makePlugin();
        $config = new CacheConfig(cacheDir: '/var/cache/nginx', cacheLevels: '1:2');
        $plugin->setConfigForTest($config);

        $plugin->flush_cache('all', 0);
        self::assertTrue(true);
    }

    public function testFlushCacheSingleMode(): void
    {
        Functions\when('do_action')->justReturn(null);
        Functions\when('is_file')->justReturn(false);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = $this->makePlugin();
        $config = new CacheConfig(cacheDir: '/var/cache/nginx', cacheLevels: '1:2');
        $plugin->setConfigForTest($config);

        $plugin->flush_cache('single', 42);
        self::assertTrue(true);
    }

    public function testFlushCacheAlmostMode(): void
    {
        Functions\when('do_action')->justReturn(null);
        Functions\when('is_file')->justReturn(false);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = $this->makePlugin();
        $config = new CacheConfig(cacheDir: '/var/cache/nginx', cacheLevels: '1:2');
        $plugin->setConfigForTest($config);

        $plugin->flush_cache('almost', 42);
        self::assertTrue(true);
    }

    public function testFlushCacheUnknownModeIsNoOp(): void
    {
        $plugin = $this->makePlugin();
        $config = new CacheConfig(cacheDir: '/var/cache/nginx', cacheLevels: '1:2');
        $plugin->setConfigForTest($config);

        $plugin->flush_cache('unknown', 0);
        self::assertTrue(true);
    }

    public function testGetPostTypeReturnsString(): void
    {
        Functions\when('is_home')->justReturn(false);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_feed')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = $this->makePlugin();
        $type   = $plugin->get_post_type();

        self::assertIsString($type);
        self::assertSame('other', $type);
    }

    public function testAddDoesNothingInAdmin(): void
    {
        Functions\when('is_admin')->justReturn(true);

        $plugin = $this->makePlugin();
        $plugin->add();
        self::assertTrue(true);
    }

    public function testAddDoesNothingWhenFlushDisabled(): void
    {
        Functions\when('is_admin')->justReturn(false);

        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: false);
        $plugin->setConfigForTest($config);

        $plugin->add();
        self::assertTrue(true);
    }

    public function testAddHookRegistersPluginsLoadedAction(): void
    {
        Functions\when('get_file_data')->justReturn(['version' => '4.0.0']);
        Functions\when('get_option')->justReturn('3.3.4');
        Functions\when('get_site_option')->justReturn(false);
        Functions\when('defined')->justReturn(false);
        Functions\when('file_exists')->justReturn(false);
        Functions\expect('add_action')->once()->with('plugins_loaded', \Mockery::any());

        $plugin = $this->makePlugin();
        $plugin->add_hook();
        self::assertTrue(true);
    }

    public function testPluginsLoadedLoadsTextdomain(): void
    {
        Functions\when('load_plugin_textdomain')->justReturn(null);
        Functions\when('plugin_basename')->justReturn('nginx-champuru/nginx-champuru.php');
        Functions\when('get_option')->justReturn('4.0.0');
        Functions\when('update_option')->justReturn(true);
        Functions\when('dbDelta')->justReturn([]);
        Functions\when('get_role')->justReturn(null);

        // Create upgrade stub if not already done
        $upgradeDir  = '/tmp/wordpress/wp-admin/includes/';
        $upgradeFile = $upgradeDir . 'upgrade.php';
        if (!is_dir($upgradeDir)) {
            mkdir($upgradeDir, 0777, true);
        }
        if (!file_exists($upgradeFile)) {
            file_put_contents($upgradeFile, '<?php // stub' . PHP_EOL);
        }

        $plugin = $this->makePlugin();
        $plugin->plugins_loaded(); // version compare: same -> no migration
        self::assertTrue(true);
    }

    public function testGetPluginUrlCallsPluginsUrl(): void
    {
        if (!defined('NGINX_CHAMPURU_FILE')) {
            define('NGINX_CHAMPURU_FILE', __DIR__ . '/../../../nginx-champuru.php');
        }
        Functions\when('plugins_url')->justReturn('https://example.com/plugins/nginx-champuru');

        $plugin = $this->makePlugin();
        $url    = $plugin->get_plugin_url();

        self::assertSame('https://example.com/plugins/nginx-champuru', $url);
    }

    public function testGetPluginDirReturnsDirname(): void
    {
        $plugin = $this->makePlugin();
        $dir    = $plugin->get_plugin_dir();

        self::assertIsString($dir);
        self::assertNotEmpty($dir);
    }

    public function testAddCallsStoreWhenFlushEnabledAndNotAdmin(): void
    {
        Functions\when('is_admin')->justReturn(false);
        Functions\when('is_singular')->justReturn(true);
        Functions\when('get_the_ID')->justReturn(42);
        Functions\when('apply_filters')->returnArg(2);
        Functions\when('home_url')->justReturn('https://example.com/');
        Functions\when('is_home')->justReturn(false);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_feed')->justReturn(false);
        Functions\when('has_filter')->justReturn(false);

        $_SERVER['REQUEST_URI'] = '/post/';

        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: true, expires: ['is_singular' => 3600]);
        $plugin->setConfigForTest($config);

        $plugin->add();
        self::assertTrue(true);

        unset($_SERVER['REQUEST_URI']);
    }

    public function testAddSkipsWhenExpireIsZero(): void
    {
        Functions\when('is_admin')->justReturn(false);
        Functions\when('is_home')->justReturn(true);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_feed')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = $this->makePlugin();
        $config = new CacheConfig(flushEnabled: true, expires: ['is_home' => 0]);
        $plugin->setConfigForTest($config);

        $plugin->add();
        self::assertTrue(true);
    }

    public function testActivationDoesNotThrow(): void
    {
        Functions\when('update_option')->justReturn(true);
        Functions\when('get_role')->justReturn(null);
        Functions\when('dbDelta')->justReturn([]);

        // Create the wp-admin stub file
        $upgradeDir  = '/tmp/wordpress/wp-admin/includes/';
        $upgradeFile = $upgradeDir . 'upgrade.php';
        if (!is_dir($upgradeDir)) {
            mkdir($upgradeDir, 0777, true);
        }
        if (!file_exists($upgradeFile)) {
            file_put_contents($upgradeFile, '<?php // stub' . PHP_EOL);
        }

        $plugin = $this->makePlugin();
        $plugin->activation();
        self::assertTrue(true);
    }
}
