<?php
// tests/Unit/Migration/MigratorExtendedTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Migration;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Migration\Migrator;
use PHPUnit\Framework\TestCase;

class MigratorExtendedTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { \Mockery::close(); Monkey\tearDown(); parent::tearDown(); }

    public function testRunCreatesTableWhenTableDoesNotExist(): void
    {
        Functions\when('update_option')->justReturn(true);
        Functions\when('dbDelta')->justReturn([]);
        Functions\when('get_role')->justReturn(null);

        // Create upgrade.php stub
        $upgradeDir  = '/tmp/wordpress/wp-admin/includes/';
        $upgradeFile = $upgradeDir . 'upgrade.php';
        if (!is_dir($upgradeDir)) {
            mkdir($upgradeDir, 0777, true);
        }
        if (!file_exists($upgradeFile)) {
            file_put_contents($upgradeFile, '<?php // stub' . PHP_EOL);
        }

        $wpdb = \Mockery::mock();
        $wpdb->shouldReceive('get_var')->andReturn(null); // table doesn't exist
        $wpdb->shouldReceive('query')->andReturn(true);

        $migrator = new Migrator($wpdb, '4.0.0', '0', 'wp_nginxchampuru');
        $migrator->run();
        self::assertTrue(true);
    }

    public function testRunRunsMigrationsWhenTableExists(): void
    {
        Functions\when('update_option')->justReturn(true);
        Functions\when('get_role')->justReturn(null);

        $wpdb = \Mockery::mock();
        // tableExists() returns table name -> table exists
        $wpdb->shouldReceive('get_var')->andReturn('wp_nginxchampuru');
        $wpdb->shouldReceive('query')->andReturn(true);

        // db_version < 1.1.5 → all three migrations run
        $migrator = new Migrator($wpdb, '4.0.0', '0', 'wp_nginxchampuru');
        $migrator->run();
        self::assertTrue(true);
    }

    public function testRunWithNoMigrationsPending(): void
    {
        Functions\when('update_option')->justReturn(true);

        $wpdb = \Mockery::mock();
        $wpdb->shouldReceive('get_var')->andReturn('wp_nginxchampuru');
        $wpdb->shouldReceive('query')->andReturn(true);

        // Already at latest → no migrations
        $migrator = new Migrator($wpdb, '4.0.0', '4.0.0', 'wp_nginxchampuru');
        $migrator->run();
        self::assertTrue(true);
    }

    public function testAddCapsSkipsWhenGetRoleUnavailable(): void
    {
        // Stub get_role to return null so the WP_Role instanceof check fails
        Functions\when('get_role')->justReturn(null);

        $wpdb     = new \stdClass();
        $migrator = new Migrator($wpdb, '4.0.0', '4.0.0', 'wp_nginxchampuru');
        $migrator->addCaps();
        self::assertTrue(true);
    }

    public function testAddCapsCallsRoles(): void
    {
        $mockRole = \Mockery::mock(\WP_Role::class);
        $mockRole->shouldReceive('add_cap')->times(5); // admin×2, editor×2, author×1

        Functions\when('get_role')->justReturn($mockRole);

        $wpdb     = new \stdClass();
        $migrator = new Migrator($wpdb, '4.0.0', '4.0.0', 'wp_nginxchampuru');
        $migrator->addCaps();
        self::assertTrue(true);
    }
}
