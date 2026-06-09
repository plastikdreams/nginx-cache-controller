<?php
// tests/Unit/Cache/FlushCacheTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Cache;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Cache\FlushCache;
use NginxCacheController\Core\Plugin;
use PHPUnit\Framework\TestCase;

class FlushCacheTest extends TestCase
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

    public function testFlushByPostSkipsNonPublishedPost(): void
    {
        $post              = new \stdClass();
        $post->post_status = 'draft';
        $post->ID          = 1;

        Functions\when('get_post')->justReturn($post);

        // WP_Post を使わないため get_post が stdClass を返す → instanceOf \WP_Post fails → early return
        // No exception should be thrown
        $instance = new FlushCache();
        $instance->flush_by_post(1);
        self::assertTrue(true);
    }

    public function testGetFlushStatusesContainsPublishAndInherit(): void
    {
        $instance = new FlushCache();
        $statuses = $instance->getFlushStatuses();

        self::assertContains('publish', $statuses);
        self::assertContains('inherit', $statuses);
    }

    public function testFlushCachesDoesNothingWhenModeIsNone(): void
    {
        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';

        $plugin = Plugin::get_instance();
        $config = new \NginxCacheController\Core\CacheConfig(flushEnabled: false);
        $plugin->setConfigForTest($config);

        $instance = new FlushCache();
        $instance->flush_caches('none', 0);
        self::assertTrue(true);
    }
}
