<?php
// src/Core/FlushMode.php
declare(strict_types=1);

namespace NginxCacheController\Core;

enum FlushMode: string
{
    case None   = 'none';
    case Single = 'single';
    case Almost = 'almost';
    case All    = 'all';

    public static function fromOption(string $value): self
    {
        return self::tryFrom($value) ?? self::None;
    }
}
