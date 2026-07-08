<?php
// src/Core/CacheFileResolver.php
declare(strict_types=1);

namespace NginxCacheController\Core;

final class CacheFileResolver
{
    /**
     * Nginx cache_levels アルゴリズム（末尾から文字を取る）でファイルパスを解決する。
     * 既存の get_cache_file() の動作を完全に踏襲する。
     */
    public static function resolve(string $key, string $cacheDir, string $cacheLevels): string
    {
        // The key feeds directly into a filesystem path that is later unlink()ed.
        // Keys are normally md5 hex, but the 'nginxchampuru_get_reverse_proxy_key'
        // filter can return arbitrary strings, so strip anything that could
        // introduce path traversal ('/', '\', '..', null bytes).
        $key = (string) preg_replace('/[^A-Za-z0-9_\-]/', '', $key);

        $levels = explode(':', $cacheLevels);
        $parts  = [$cacheDir];
        $offset = 0;

        foreach ($levels as $level) {
            $offset += (int) $level;
            $parts[] = substr($key, -$offset, (int) $level);
        }

        $parts[] = $key;
        return implode('/', $parts);
    }

    /** @return string[] */
    public static function resolveMany(array $keys, string $cacheDir, string $cacheLevels): array
    {
        return array_map(
            static fn(string $k) => self::resolve($k, $cacheDir, $cacheLevels),
            $keys
        );
    }
}
