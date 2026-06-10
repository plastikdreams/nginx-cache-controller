<?php
// tests/Unit/Cache/CacheStoreExtendedTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Cache;

use Brain\Monkey;
use NginxCacheController\Cache\CacheStore;
use NginxCacheController\Core\PageType;
use PHPUnit\Framework\TestCase;

class CacheStoreExtendedTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { \Mockery::close(); Monkey\tearDown(); parent::tearDown(); }

    private function makeWpdb(string $prefix = 'wp_', array $queryResults = []): object
    {
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = $prefix;
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn($queryResults);
        return $wpdb;
    }

    public function testGetKeysForFlushAllMode(): void
    {
        $wpdb  = $this->makeWpdb();
        $store = new CacheStore($wpdb);
        $rows  = $store->getKeysForFlush('all', 0, 86400);
        self::assertIsArray($rows);
    }

    public function testGetKeysForFlushSingleMode(): void
    {
        $wpdb  = $this->makeWpdb();
        $store = new CacheStore($wpdb);
        $rows  = $store->getKeysForFlush('single', 42, 86400);
        self::assertIsArray($rows);
    }

    public function testGetKeysForFlushAlmostMode(): void
    {
        $wpdb  = $this->makeWpdb();
        $store = new CacheStore($wpdb);
        $rows  = $store->getKeysForFlush('almost', 42, 86400);
        self::assertIsArray($rows);
    }

    public function testGetKeysForFlushUnknownModeReturnsEmpty(): void
    {
        $wpdb  = $this->makeWpdb();
        $store = new CacheStore($wpdb);
        $rows  = $store->getKeysForFlush('unknown', 0, 86400);
        self::assertEmpty($rows);
    }

    public function testGetCachedObjectsReturnsList(): void
    {
        $row              = new \stdClass();
        $row->cache_id    = 1;
        $row->post_type   = 'is_home';
        $row->cache_url   = 'https://example.com/';
        $row->cache_saved = '2026-01-01 00:00:00';

        $wpdb  = $this->makeWpdb('wp_', [$row]);
        $store = new CacheStore($wpdb);
        $rows  = $store->getCachedObjects(86400);

        self::assertCount(1, $rows);
    }

    public function testDeleteByKeyCallsQuery(): void
    {
        $wpdb = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->once()->andReturnArg(0);
        $wpdb->shouldReceive('query')->once()->andReturn(1);

        $store = new CacheStore($wpdb);
        $store->deleteByKey('abc123');
        self::assertTrue(true);
    }

    public function testGetExpireLimitIsInThePast(): void
    {
        $wpdb  = $this->makeWpdb();
        $store = new CacheStore($wpdb);

        $limit = $store->getExpireLimit(3600);
        $ts    = strtotime($limit);

        self::assertLessThan(time(), $ts);
    }

    public function testAddStoresRow(): void
    {
        $wpdb = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->once()->andReturnArg(0);
        $wpdb->shouldReceive('query')->once()->andReturn(1);

        $store = new CacheStore($wpdb);
        $store->add('key123', 5, PageType::Home, 'https://example.com/');
        self::assertTrue(true);
    }
}
