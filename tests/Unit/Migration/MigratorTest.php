<?php
// tests/Unit/Migration/MigratorTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Migration;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Migration\Migrator;
use PHPUnit\Framework\TestCase;

class MigratorTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testGetPendingMigrationsWhenFreshInstall(): void
    {
        $migrator = new Migrator($this->makeMockWpdb(), '3.3.4', '0', 'wp_nginxchampuru');
        $pending  = $migrator->getPendingMigrations();

        self::assertContains('1.1.5', $pending);
        self::assertContains('1.2.1', $pending);
        self::assertContains('1.4.2', $pending);
    }

    public function testGetPendingMigrationsWhenAlreadyUpToDate(): void
    {
        $migrator = new Migrator($this->makeMockWpdb(), '3.3.4', '3.3.4', 'wp_nginxchampuru');
        $pending  = $migrator->getPendingMigrations();

        self::assertEmpty($pending);
    }

    public function testGetPendingMigrationsPartialUpgrade(): void
    {
        $migrator = new Migrator($this->makeMockWpdb(), '3.3.4', '1.1.5', 'wp_nginxchampuru');
        $pending  = $migrator->getPendingMigrations();

        self::assertNotContains('1.1.5', $pending);
        self::assertContains('1.2.1', $pending);
        self::assertContains('1.4.2', $pending);
    }

    public function testCreateTableSqlContainsExpectedColumns(): void
    {
        $migrator = new Migrator($this->makeMockWpdb(), '3.3.4', '0', 'wp_nginxchampuru');
        $sql      = $migrator->getCreateTableSql();

        self::assertStringContainsString('cache_key', $sql);
        self::assertStringContainsString('cache_id', $sql);
        self::assertStringContainsString('cache_type', $sql);
        self::assertStringContainsString('cache_url', $sql);
        self::assertStringContainsString('cache_saved', $sql);
    }

    private function makeMockWpdb(): object
    {
        // wpdb の最低限スタブ（実際のDBは不要）
        $wpdb = new \stdClass();
        $wpdb->get_var   = fn() => null;
        $wpdb->query     = fn() => true;
        $wpdb->last_error = '';
        return $wpdb;
    }
}
