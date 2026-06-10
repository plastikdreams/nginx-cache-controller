# Nginx Cache Controller — Specifications

## Directory Structure

```
nginx-cache-controller/
├── nginx-champuru.php          Bootstrap file; registers autoloader, defines constants, registers hooks
├── uninstall.php               Cleanup on plugin deletion
├── src/
│   ├── Core/
│   │   ├── FlushMode.php       Backed enum: none | single | almost | all
│   │   ├── PageType.php        Backed enum: is_home | is_archive | is_singular | is_feed | other
│   │   ├── CacheConfig.php     Value object holding all resolved settings (readonly constructor properties)
│   │   ├── CacheKey.php        MD5-based cache key generation with filter override
│   │   ├── CacheFileResolver.php  Resolves Nginx cache file paths from key + levels
│   │   └── Plugin.php          Singleton orchestrator; public API consumed by all other classes
│   ├── Http/
│   │   └── CachingHeaders.php  Sends X-Accel-Expires, Last-Modified, handles nonce_life extension
│   ├── Cache/
│   │   ├── FlushCache.php      Hooks into save_post, comment_post, AJAX flush actions
│   │   └── CacheStore.php      All database operations (REPLACE, SELECT, DELETE) on wp_nginxchampuru
│   ├── Admin/
│   │   ├── AdminPage.php       Single-site settings page (Settings > Nginx Cache)
│   │   ├── AdminBar.php        Admin bar menu with flush buttons
│   │   ├── NetworkAdminPage.php  Network admin settings page and AJAX flush-all-sites handler
│   │   └── views/
│   │       ├── admin-panel.php        HTML template for single-site settings
│   │       └── network-admin-panel.php  HTML template for network settings
│   ├── Multisite/
│   │   ├── SiteConfig.php      Resolves CacheConfig by merging network options → site options → NCC_CACHE_DIR constant
│   │   └── NetworkManager.php  Iterates all sites via switch_to_blog and calls flush on each
│   ├── Cli/
│   │   └── NginxCommand.php    WP_CLI_Command: `wp nginx flush` and `wp nginx list`
│   └── Migration/
│       └── Migrator.php        Incremental DB schema migrations (versions 1.1.5, 1.2.1, 1.4.2)
├── tests/                      PHPUnit test suite (147 tests, 87.28% line coverage)
├── languages/                  .pot and .po/.mo translation files
├── css/                        Compiled admin stylesheets
└── js/                         js.cookie.js for front-end comment author prefill
```

## PHP 8.5 Features

### Backed Enums

`FlushMode` and `PageType` are backed enums (`enum Name: string`). This eliminates the previous class-constants pattern and makes invalid values impossible at the type level.

```php
enum FlushMode: string {
    case None   = 'none';
    case Single = 'single';
    case Almost = 'almost';
    case All    = 'all';

    public static function fromOption(string $value): self {
        return self::tryFrom($value) ?? self::None;
    }
}
```

### Readonly Constructor Property Promotion

`CacheConfig` uses constructor property promotion with `readonly` to create an immutable value object. All properties are promoted directly from the constructor signature.

```php
final class CacheConfig {
    public function __construct(
        public readonly string    $cacheDir       = '/var/cache/nginx',
        public readonly string    $cacheLevels    = '1:2',
        public readonly FlushMode $publishMode    = FlushMode::Almost,
        public readonly FlushMode $commentMode    = FlushMode::Single,
        public readonly bool      $flushEnabled   = false,
        public readonly bool      $addLastModified = false,
        public readonly array     $expires        = [],
    ) {}
}
```

### Match Expressions

`Plugin::get_flush_method()` and `Migrator::runMigration()` use `match` instead of `switch`:

```php
return match ($hook) {
    'publish' => $this->config->publishMode->value,
    'comment' => $this->config->commentMode->value,
    default   => FlushMode::None->value,
};
```

### Union Types

`CachingHeaders::nonce_life()` accepts `int|float` and returns `int|float`:

```php
public function nonce_life(int|float $life): int|float { ... }
```

## Multisite Support

### Settings Hierarchy

The `SiteConfig::resolve()` method builds a `CacheConfig` by reading settings in the following priority order (highest first):

| Priority | Source | Scope |
|---|---|---|
| 1 | `NCC_CACHE_DIR` constant | Cache directory only |
| 2 | Per-site option (`get_option`) | `cache_dir`, flush modes, expiry times |
| 3 | Network option (`get_site_option`) | `cache_dir`, `cache_levels` |
| 4 | Built-in default | All settings |

On single-site installs, `get_site_option()` falls through to `get_option()`, so the same code path handles both environments.

### Network Options

Network-wide settings are stored with `update_site_option` / `get_site_option`:

| Option | Default |
|---|---|
| `nginxchampuru-network-cache_dir` | `/var/cache/nginx` |
| `nginxchampuru-network-cache_levels` | `1:2` |
| `nginxchampuru-network-default_expires` | `[]` |
| `nginxchampuru-network-flush_enabled` | `0` |

Per-site settings are stored with `update_option` / `get_option` (same names as single-site).

### Database Table Naming

`CacheStore` uses `$wpdb->prefix . 'nginxchampuru'`. On multisite, WordPress sets `$wpdb->prefix` to the blog-specific prefix when `switch_to_blog()` is active, so:

- Main site: `wp_nginxchampuru`
- Site 2: `wp_2_nginxchampuru`
- Site 3: `wp_3_nginxchampuru`

### Cross-Site Flush

`NetworkManager::flushAllSites()` uses the WordPress `switch_to_blog` / `restore_current_blog` pattern to iterate every site and call `Plugin::flush_cache('all', 0)` in the correct blog context:

```php
foreach (get_sites(['number' => 0]) as $site) {
    switch_to_blog((int) $site->blog_id);
    if ($plugin->is_enable_flush()) {
        $plugin->transientExec('flush_cache', 'all', 0);
    }
    restore_current_blog();
}
```

## Cache Key Algorithm

1. The cache key is the MD5 hash of the full URL (`scheme://host/path?query`).
2. If the `nginxchampuru_get_reverse_proxy_key` filter has listeners, the filter return value is used instead of the MD5.
3. `CacheFileResolver::resolve()` converts the key to a file path using the Nginx `cache_levels` algorithm: characters are taken from the **end** of the hash, not the beginning.

For levels `1:2`:
- Take the last 1 character — first subdirectory.
- Take the next 2 characters (positions -3 to -2) — second subdirectory.

Example — key `abc123def456` with levels `1:2` and dir `/var/cache/nginx`:
```
/var/cache/nginx/6/45/abc123def456
```

`CacheFileResolver::resolveMany()` applies the same logic to an array of keys.

## Flush Modes

| Mode | DB value | Behavior |
|---|---|---|
| None | `none` | No cache is flushed |
| Single | `single` | Flush the current post/page and all feed caches |
| Almost | `almost` | Flush home, archive, feed, other, and the specific post; leave unrelated single post caches intact |
| All | `all` | Flush every cached URL within the max-expire window |

`FlushMode::fromOption()` uses `tryFrom()` and falls back to `None` for unknown values, preventing exceptions from corrupted option values.

## Page Types

| Enum case | DB value | WordPress condition |
|---|---|---|
| `PageType::Home` | `is_home` | `is_home()` |
| `PageType::Archive` | `is_archive` | `is_archive()` |
| `PageType::Singular` | `is_singular` | `is_singular()` |
| `PageType::Feed` | `is_feed` | `is_feed()` |
| `PageType::Other` | `other` | default |

`PageType::fromWP()` evaluates WordPress template conditional tags in order and applies the `nginxchampuru_get_post_type` filter for backward compatibility.

## Backward Compatibility

The plugin maintains full backward compatibility with v3.x:

- All WordPress filter and action hook names are unchanged.
- All `get_option` / `update_option` key names are unchanged.
- WP-CLI command names and flags are unchanged.
- `class_alias('NginxCacheController\Core\Plugin', 'NginxChampuru')` is declared in `nginx-champuru.php` so any code calling `NginxChampuru::get_instance()` continues to work.
- `Plugin::get_flush_method()` returns a string (the `FlushMode` backing value) rather than a `FlushMode` enum so callers comparing against string literals (`'almost'`, `'single'`, etc.) are unaffected.
- `Plugin::get_post_type()` returns a string (the `PageType` backing value).

## Database Schema

```sql
CREATE TABLE `wp_nginxchampuru` (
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
);
```

`cache_key` is the MD5 hash and serves as the primary key, making `REPLACE INTO` an efficient upsert.

## Test Coverage

147 tests with 87.28% line coverage, run with PHPUnit. Tests use a custom bootstrap that stubs WordPress functions so no running WordPress install is needed.
