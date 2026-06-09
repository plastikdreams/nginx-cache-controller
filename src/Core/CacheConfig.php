<?php
// src/Core/CacheConfig.php
declare(strict_types=1);

namespace NginxCacheController\Core;

final class CacheConfig
{
    public function __construct(
        public readonly string    $cacheDir        = '/var/cache/nginx',
        public readonly string    $cacheLevels      = '1:2',
        public readonly FlushMode $publishMode      = FlushMode::Almost,
        public readonly FlushMode $commentMode      = FlushMode::Single,
        public readonly bool      $flushEnabled     = false,
        public readonly bool      $addLastModified  = false,
        public readonly array     $expires          = [],
    ) {}

    public function withExpires(array $expires): self
    {
        return new self(
            cacheDir:        $this->cacheDir,
            cacheLevels:     $this->cacheLevels,
            publishMode:     $this->publishMode,
            commentMode:     $this->commentMode,
            flushEnabled:    $this->flushEnabled,
            addLastModified: $this->addLastModified,
            expires:         $expires,
        );
    }

    public function maxExpire(): int
    {
        if (!empty($this->expires)) {
            return (int) max($this->expires);
        }
        return 86400;
    }

    public function expireFor(string $pageTypeDbValue): int
    {
        return isset($this->expires[$pageTypeDbValue])
            ? (int) $this->expires[$pageTypeDbValue]
            : $this->maxExpire();
    }
}
