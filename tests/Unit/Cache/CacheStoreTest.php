<?php
// tests/Unit/Cache/CacheStoreTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Cache;

use Brain\Monkey;
use NginxCacheController\Cache\CacheStore;
use NginxCacheController\Core\PageType;
use PHPUnit\Framework\TestCase;

class CacheStoreTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { \Mockery::close(); Monkey\tearDown(); parent::tearDown(); }

    public function testTableNameUsesWpdbPrefix(): void
    {
        $wpdb         = $this->makeWpdb('wp_');
        $store        = new CacheStore($wpdb);
        self::assertSame('wp_nginxchampuru', $store->getTable());
    }

    public function testTableNameWithMultisitePrefix(): void
    {
        $wpdb         = $this->makeWpdb('wp_2_');
        $store        = new CacheStore($wpdb);
        self::assertSame('wp_2_nginxchampuru', $store->getTable());
    }

    public function testAddCallsQuery(): void
    {
        $wpdb = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->once()->andReturnArg(0);
        $wpdb->shouldReceive('query')->once()->andReturn(1);

        $store = new CacheStore($wpdb);
        $store->add('abc123', 42, PageType::Singular, 'https://example.com/post/');

        // Mockery verifies the call count on close()
        self::assertTrue(true);
    }

    public function testGetExpireLimitReturnsFormattedDate(): void
    {
        $wpdb  = $this->makeWpdb('wp_');
        $store = new CacheStore($wpdb);

        $limit = $store->getExpireLimit(3600);
        // UTC ISO形式の日付文字列であることを確認
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $limit);
    }

    private function makeWpdb(string $prefix): object
    {
        $wpdb = \Mockery::mock();
        $wpdb->prefix = $prefix;
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);
        return $wpdb;
    }
}
