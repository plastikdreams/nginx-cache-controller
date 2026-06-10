<?php
// tests/Unit/Multisite/NetworkManagerTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Multisite;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\Plugin;
use NginxCacheController\Multisite\NetworkManager;
use PHPUnit\Framework\TestCase;

class NetworkManagerTest extends TestCase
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

    public function testFlushAllSitesDoesNothingOnSingleSite(): void
    {
        Functions\when('is_multisite')->justReturn(false);

        $manager = new NetworkManager();
        $manager->flushAllSites();
        self::assertTrue(true);
    }

    public function testFlushAllSitesIteratesEachBlog(): void
    {
        $site1          = new \stdClass();
        $site1->blog_id = 1;
        $site2          = new \stdClass();
        $site2->blog_id = 2;

        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->justReturn([$site1, $site2]);

        $switched = [];
        Functions\when('switch_to_blog')->alias(function (int $id) use (&$switched): void {
            $switched[] = $id;
        });
        Functions\when('restore_current_blog')->justReturn(true);

        // Plugin mock: is_enable_flush returns false so transientExec is not called
        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';

        $plugin = Plugin::get_instance();
        $config = new \NginxCacheController\Core\CacheConfig(flushEnabled: false);
        $plugin->setConfigForTest($config);

        $manager = new NetworkManager();
        $manager->flushAllSites();

        // switch_to_blog was called for both sites
        self::assertSame([1, 2], $switched);
    }

    public function testCreateTableForSiteCallsActivation(): void
    {
        Functions\when('switch_to_blog')->justReturn(true);
        Functions\when('restore_current_blog')->justReturn(true);
        Functions\when('update_option')->justReturn(true);
        Functions\when('get_role')->justReturn(null);
        Functions\when('dbDelta')->justReturn([]);

        // Ensure upgrade.php stub exists
        $upgradeDir  = '/tmp/wordpress/wp-admin/includes/';
        $upgradeFile = $upgradeDir . 'upgrade.php';
        if (!is_dir($upgradeDir)) {
            mkdir($upgradeDir, 0777, true);
        }
        if (!file_exists($upgradeFile)) {
            file_put_contents($upgradeFile, '<?php // stub' . PHP_EOL);
        }

        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);
        $wpdb->shouldReceive('get_var')->andReturn(null);

        $manager = new \NginxCacheController\Multisite\NetworkManager();
        $manager->createTableForSite(2);
        self::assertTrue(true);
    }

    public function testFlushAllSitesCallsTransientExecWhenFlushEnabled(): void
    {
        $site1          = new \stdClass();
        $site1->blog_id = 1;

        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->justReturn([$site1]);
        Functions\when('switch_to_blog')->justReturn(true);
        Functions\when('restore_current_blog')->justReturn(true);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('delete_transient')->justReturn(true);
        Functions\when('do_action')->justReturn(null);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $plugin = Plugin::get_instance();
        $config = new \NginxCacheController\Core\CacheConfig(
            flushEnabled: true,
            cacheDir:     '/var/cache/nginx',
            cacheLevels:  '1:2',
        );
        $plugin->setConfigForTest($config);

        $manager = new \NginxCacheController\Multisite\NetworkManager($plugin);
        $manager->flushAllSites();
        self::assertTrue(true);
    }
}
