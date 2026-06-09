<?php
// src/Migration/Migrator.php
declare(strict_types=1);

namespace NginxCacheController\Migration;

final class Migrator
{
    /** マイグレーションバージョン（昇順で定義） */
    private const VERSIONS = ['1.1.5', '1.2.1', '1.4.2'];

    public function __construct(
        private readonly object $wpdb,
        private readonly string $pluginVersion,
        private string          $dbVersion,
        private readonly string $table,
    ) {}

    /** @return string[] 未適用のマイグレーションバージョン一覧 */
    public function getPendingMigrations(): array
    {
        return array_values(array_filter(
            self::VERSIONS,
            fn(string $v) => version_compare($this->dbVersion, $v, '<'),
        ));
    }

    public function getCreateTableSql(): string
    {
        return "CREATE TABLE `{$this->table}` (
            `cache_key`   varchar(32)         NOT NULL,
            `cache_id`    bigint unsigned      NOT NULL DEFAULT 0,
            `cache_type`  varchar(11)          NOT NULL,
            `cache_url`   varchar(256)         DEFAULT NULL,
            `cache_saved` timestamp            NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`cache_key`),
            KEY `cache_id`    (`cache_id`),
            KEY `cache_saved` (`cache_saved`),
            KEY `cache_url`   (`cache_url`),
            KEY `cache_type`  (`cache_type`)
        );";
    }

    public function run(): void
    {
        if ($this->tableExists()) {
            foreach ($this->getPendingMigrations() as $version) {
                $this->runMigration($version);
            }
        } else {
            $this->createTable();
        }
        update_option('nginxchampuru-db_version', $this->pluginVersion);
        $this->dbVersion = $this->pluginVersion;
    }

    public function createTable(): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($this->getCreateTableSql());
    }

    private function tableExists(): bool
    {
        return $this->wpdb->get_var("SHOW TABLES LIKE '{$this->table}'") === $this->table;
    }

    private function runMigration(string $version): void
    {
        match ($version) {
            '1.1.5' => $this->migrate115(),
            '1.2.1' => $this->migrate121(),
            '1.4.2' => $this->migrate142(),
        };
    }

    private function migrate115(): void
    {
        $this->wpdb->query("ALTER TABLE `{$this->table}` ADD COLUMN `cache_url` varchar(256)");
    }

    private function migrate121(): void
    {
        $this->wpdb->query(
            "ALTER TABLE `{$this->table}` ADD COLUMN `cache_saved` timestamp DEFAULT CURRENT_TIMESTAMP NOT NULL"
        );
        $this->wpdb->query("ALTER TABLE `{$this->table}` ADD INDEX `cache_saved`(`cache_saved`)");
        $this->wpdb->query("ALTER TABLE `{$this->table}` ADD INDEX `cache_url`(`cache_url`)");
        $this->wpdb->query("UPDATE `{$this->table}` SET `cache_saved` = CURRENT_TIMESTAMP");
    }

    private function migrate142(): void
    {
        $this->addCaps();
    }

    public function addCaps(): void
    {
        if (!function_exists('get_role')) {
            return;
        }

        $adminRole = get_role('administrator');
        if ($adminRole instanceof \WP_Role) {
            $adminRole->add_cap('flush_cache_single');
            $adminRole->add_cap('flush_cache_all');
        }

        $editorRole = get_role('editor');
        if ($editorRole instanceof \WP_Role) {
            $editorRole->add_cap('flush_cache_single');
            $editorRole->add_cap('flush_cache_all');
        }

        $authorRole = get_role('author');
        if ($authorRole instanceof \WP_Role) {
            $authorRole->add_cap('flush_cache_single');
        }
    }
}
