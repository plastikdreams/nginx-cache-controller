<?php
// src/Core/CacheKey.php
declare(strict_types=1);

namespace NginxCacheController\Core;

final class CacheKey
{
    public static function generate(string $url): string
    {
        if (has_filter('nginxchampuru_get_reverse_proxy_key')) {
            return (string) apply_filters('nginxchampuru_get_reverse_proxy_key', $url);
        }
        return md5($url);
    }
}
