<?php
// src/Multisite/SiteConfig.php
declare(strict_types=1);

namespace NginxCacheController\Multisite;

use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;

final class SiteConfig
{
    /**
     * ネットワーク設定（全サイット共通）とサイット設定をマージして CacheConfig を返す。
     * シングルサイットでは get_site_option() = get_option() となるため同じコードパスで動作する。
     */
    public static function resolve(): CacheConfig
    {
        $cacheDir = self::resolveCacheDir();

        return new CacheConfig(
            cacheDir:        $cacheDir,
            cacheLevels:     (string) (get_site_option('nginxchampuru-network-cache_levels', false) ?: '1:2'),
            publishMode:     FlushMode::fromOption((string) (get_option('nginxchampuru-publish', false) ?: 'almost')),
            commentMode:     FlushMode::fromOption((string) (get_option('nginxchampuru-comment', false) ?: 'single')),
            flushEnabled:    (bool) get_option('nginxchampuru-enable_flush', 0),
            addLastModified: (bool) get_option('nginxchampuru-add_last_modified', 0),
            expires:         (array) (get_option('nginxchampuru-cache_expires', []) ?: []),
        );
    }

    private static function resolveCacheDir(): string
    {
        // 定数 NCC_CACHE_DIR が定義されていればそれを優先
        if (defined('NCC_CACHE_DIR') && file_exists(\NCC_CACHE_DIR)) {
            return \NCC_CACHE_DIR;
        }
        // サイット設定 → ネットワーク設定の順で取得
        $siteDir = (string) (get_option('nginxchampuru-cache_dir', false) ?: '');
        if ($siteDir !== '') {
            return $siteDir;
        }
        return (string) (get_site_option('nginxchampuru-network-cache_dir', false) ?: '/var/cache/nginx');
    }
}
