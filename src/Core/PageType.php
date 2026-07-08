<?php
// src/Core/PageType.php
declare(strict_types=1);

namespace NginxCacheController\Core;

enum PageType: string
{
    case Home     = 'is_home';
    case Archive  = 'is_archive';
    case Singular = 'is_singular';
    case Feed     = 'is_feed';
    case Other    = 'other';

    /** WordPress テンプレート条件タグからページ種別を返す */
    public static function fromWP(): self
    {
        $type = match (true) {
            is_home()     => self::Home,
            is_archive()  => self::Archive,
            is_singular() => self::Singular,
            is_feed()     => self::Feed,
            default       => self::Other,
        };

        // 後方互換フィルター: 'nginxchampuru_get_post_type' は文字列を受け取る
        $filtered = apply_filters('nginxchampuru_get_post_type', $type->value);
        return self::tryFrom($filtered) ?? $type;
    }

    /** DBカラム用の文字列値（後方互換） */
    public function dbValue(): string
    {
        return $this->value;
    }
}
