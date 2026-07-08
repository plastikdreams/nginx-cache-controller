<?php
// src/Core/Plugin.php
declare(strict_types=1);

namespace NginxCacheController\Core;

use NginxCacheController\Cache\CacheStore;
use NginxCacheController\Migration\Migrator;
use NginxCacheController\Multisite\SiteConfig;

final class Plugin
{
    private static ?self $instance = null;

    private string  $version         = '';
    private string  $dbVersion       = '';
    private int     $transientTimeout = 60;
    private CacheConfig $config;

    private function __construct(private readonly object $wpdb) {}

    public static function get_instance(): static
    {
        if (self::$instance === null) {
            global $wpdb;
            self::$instance = new self($wpdb);
        }
        return self::$instance;
    }

    public function add_hook(): void
    {
        $data          = get_file_data(\NGINX_CHAMPURU_FILE, ['version' => 'Version']);
        $this->version = $data['version'];
        $this->dbVersion = (string) get_option('nginxchampuru-db_version', '0');
        $this->config  = SiteConfig::resolve();

        add_action('plugins_loaded', [$this, 'plugins_loaded']);
    }

    public function plugins_loaded(): void
    {
        load_plugin_textdomain(
            'nginxchampuru',
            false,
            dirname(plugin_basename(\NGINX_CHAMPURU_FILE)) . '/languages',
        );

        if (version_compare($this->version, $this->dbVersion) > 0) {
            $migrator = new Migrator($this->wpdb, $this->version, $this->dbVersion, $this->getStore()->getTable());
            $migrator->run();
            $this->dbVersion = $this->version;
        }
    }

    public function activation(): void
    {
        $store    = $this->getStore();
        $migrator = new Migrator($this->wpdb, $this->version ?: '3.3.4', $this->dbVersion, $store->getTable());
        $migrator->createTable();
        $migrator->addCaps();
        update_option('nginxchampuru-db_version', $this->version ?: '3.3.4');
    }

    public function is_enable_flush(): bool
    {
        if (defined('WP_CLI') && WP_CLI) {
            return true;
        }
        return $this->config->flushEnabled;
    }

    public function add_last_modified(): bool
    {
        return $this->is_enable_flush() && $this->config->addLastModified;
    }

    public function get_cache_levels(): string
    {
        return $this->config->cacheLevels;
    }

    /** @return string FlushMode の backing value（後方互換のため文字列で返す） */
    public function get_flush_method(string $hook): string
    {
        return match ($hook) {
            'publish' => $this->config->publishMode->value,
            'comment' => $this->config->commentMode->value,
            default   => FlushMode::None->value,
        };
    }

    public function get_expire(): int
    {
        $type = $this->get_post_type();
        return $this->config->expireFor($type);
    }

    /** @return string PageType の dbValue（後方互換のため文字列で返す） */
    public function get_post_type(): string
    {
        return PageType::fromWP()->dbValue();
    }

    public function get_cache_key(?string $url = null): string
    {
        return CacheKey::generate($url ?? $this->get_the_url());
    }

    /** @return string[] キャッシュファイルパスの配列 */
    public function get_cache(string|array $key, ?string $url = null): array
    {
        $keys = (array) $key;

        if (has_filter('nginxchampuru_get_cache')) {
            $resolvedUrl = $url ?? $this->get_the_url();
            return (array) apply_filters('nginxchampuru_get_cache', $keys[0] ?? '', $resolvedUrl);
        }

        return CacheFileResolver::resolveMany($keys, $this->get_cache_dir(), $this->get_cache_levels());
    }

    public function get_cache_dir(): string
    {
        return $this->config->cacheDir;
    }

    public function get_the_url(): string
    {
        $base = preg_replace('#(https?)://([^/]+)/.*$#i', '$1://$2', home_url());
        $uri  = $_SERVER['REQUEST_URI'] ?? '/';
        return (string) apply_filters('nginxchampuru_get_the_url', $base . $uri);
    }

    public function get_plugin_url(): string
    {
        return plugins_url('', \NGINX_CHAMPURU_FILE);
    }

    public function get_plugin_dir(): string
    {
        return dirname(\NGINX_CHAMPURU_FILE);
    }

    public function add(): void
    {
        if (is_admin() || !$this->is_enable_flush() || $this->get_expire() <= 0) {
            return;
        }

        $postId  = (int) apply_filters('nginxchampuru_get_post_id', is_singular() ? (int) get_the_ID() : 0);
        $this->getStore()->add(
            $this->get_cache_key(),
            $postId,
            PageType::fromWP(),
            $this->get_the_url(),
        );
    }

    public function transientExec(string $callback, mixed ...$params): void
    {
        if (!$this->is_enable_flush()) {
            return;
        }
        if (get_transient('nginxchampuru_flush')) {
            wp_die('Now removing cache. Please try after.');
        }
        set_transient('nginxchampuru_flush', 1, $this->transientTimeout);
        $this->$callback(...$params);
        delete_transient('nginxchampuru_flush');
    }

    public function get_cached_objects(): array
    {
        return $this->getStore()->getCachedObjects($this->config->maxExpire());
    }

    public function flush_this(string $url): void
    {
        if (empty($url)) {
            return;
        }

        do_action('nginxchampuru_flush_cache', $url);

        $id = (int) url_to_postid($url);
        if ($id > 0) {
            $this->flush_cache('single', $id);
            return;
        }

        $key   = $this->get_cache_key($url);
        $files = $this->get_cache($key, $url);
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->getStore()->deleteByKey($key);
    }

    public function flush_cache(string $mode, int $id = 0): void
    {
        $store = $this->getStore();
        $rows  = $store->getKeysForFlush($mode, $id, $this->config->maxExpire());

        $purgeKeys = [];
        foreach ($rows as $row) {
            $url = $row->cache_url ?? '';
            do_action('nginxchampuru_flush_cache', $url);

            $files = $this->get_cache([$row->cache_key], $url);
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            $purgeKeys[] = $row->cache_key;
        }

        foreach ($purgeKeys as $key) {
            $store->deleteByKey($key);
        }
    }

    public function getStore(): CacheStore
    {
        return new CacheStore($this->wpdb);
    }

    /** テスト用: CacheConfig を直接注入する */
    public function setConfigForTest(CacheConfig $config): void
    {
        $this->config = $config;
    }

    /** テスト間でシングルトンをリセットする */
    public static function resetInstanceForTest(): void
    {
        self::$instance = null;
    }
}
