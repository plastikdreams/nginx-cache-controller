<?php
// src/Cache/CacheStore.php
declare(strict_types=1);

namespace NginxCacheController\Cache;

use NginxCacheController\Core\PageType;

final class CacheStore
{
    private readonly string $table;

    public function __construct(private readonly object $wpdb)
    {
        $this->table = $wpdb->prefix . 'nginxchampuru';
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function add(string $key, int $postId, PageType $type, string $url): void
    {
        $sql = $this->prepare(
            "REPLACE INTO `{$this->table}` VALUES(%s, %d, %s, %s, CURRENT_TIMESTAMP)",
            $key,
            $postId,
            $type->dbValue(),
            $url,
        );
        $this->query($sql);
    }

    /** @return object[] */
    public function getCachedObjects(int $maxExpireSeconds): array
    {
        $limit = $this->getExpireLimit($maxExpireSeconds);
        $sql   = $this->prepare(
            "SELECT DISTINCT `cache_id`, `cache_type` AS post_type,
             IFNULL(`cache_url`,'') AS `cache_url`, `cache_saved`
             FROM `{$this->table}` WHERE `cache_saved` > %s",
            $limit,
        );
        return $this->getResults($sql);
    }

    /**
     * @return object[] cache_key, cache_id, cache_type, cache_url を持つ行
     */
    public function getKeysForFlush(string $mode, int $id, int $maxExpireSeconds): array
    {
        $limit = $this->getExpireLimit($maxExpireSeconds);

        $sql = match ($mode) {
            'all' => $this->prepare(
                "SELECT DISTINCT `cache_key`, `cache_id`, `cache_type`, IFNULL(`cache_url`,'') AS `cache_url`
                 FROM `{$this->table}` WHERE `cache_saved` > %s",
                $limit,
            ),
            'single' => $this->prepare(
                "SELECT DISTINCT `cache_key`, `cache_id`, `cache_type`, IFNULL(`cache_url`,'') AS `cache_url`
                 FROM `{$this->table}`
                 WHERE (`cache_id` = %d AND `cache_saved` > %s) OR (`cache_type` = 'is_feed')",
                $id,
                $limit,
            ),
            'almost' => $this->prepare(
                "SELECT DISTINCT `cache_key`, `cache_id`, `cache_type`, IFNULL(`cache_url`,'') AS `cache_url`
                 FROM `{$this->table}`
                 WHERE `cache_saved` > %s
                   AND (`cache_id` = %d OR `cache_type` IN ('is_home','is_archive','is_feed','other'))",
                $limit,
                $id,
            ),
            default => null,
        };

        return $sql ? $this->getResults($sql) : [];
    }

    public function deleteByKey(string $key): void
    {
        $sql = $this->prepare("DELETE FROM `{$this->table}` WHERE `cache_key` = %s", $key);
        $this->query($sql);
    }

    private function prepare(string $sql, mixed ...$args): string
    {
        return ($this->wpdb->prepare)($sql, ...$args);
    }

    private function query(string $sql): int|bool
    {
        return ($this->wpdb->query)($sql);
    }

    /** @return object[] */
    private function getResults(string $sql): array
    {
        return ($this->wpdb->get_results)($sql);
    }

    /** gmdate を使って UTC で expire limit を計算する（timezone 非依存） */
    public function getExpireLimit(int $maxExpireSeconds): string
    {
        return gmdate('Y-m-d H:i:s', time() - $maxExpireSeconds);
    }
}
