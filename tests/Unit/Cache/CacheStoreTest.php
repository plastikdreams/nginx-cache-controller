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
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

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
        $wpdb    = $this->makeWpdb('wp_');
        $queries = [];
        $wpdb->query = function (string $sql) use (&$queries): int {
            $queries[] = $sql;
            return 1;
        };

        $store = new CacheStore($wpdb);
        $store->add('abc123', 42, PageType::Singular, 'https://example.com/post/');

        self::assertCount(1, $queries);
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
        $wpdb          = new \stdClass();
        $wpdb->prefix  = $prefix;
        $wpdb->prepare = fn(string $sql, mixed ...$args) => vsprintf(
            str_replace(['%s', '%d'], ["'%s'", '%d'], $sql),
            $args
        );
        $wpdb->query       = fn() => 1;
        $wpdb->get_results = fn() => [];
        $wpdb->last_error  = '';
        return $wpdb;
    }
}
