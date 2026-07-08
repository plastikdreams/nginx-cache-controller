# Nginx Cache Controller — Reference

## Filter and Action Hooks

All hook names are unchanged from v3.x and remain prefixed with `nginxchampuru_`.

### `nginxchampuru_get_post_type` (filter)

| Item | Value |
|---|---|
| Hook type | `add_filter` |
| Parameters | `string $type` — current page type DB value |
| Return type | `string` — must be one of: `is_home`, `is_archive`, `is_singular`, `is_feed`, `other` |
| Applied in | `PageType::fromWP()` |

```php
add_filter('nginxchampuru_get_post_type', function (string $type): string {
    return $type;
});
```

---

### `nginxchampuru_get_post_id` (filter)

| Item | Value |
|---|---|
| Hook type | `add_filter` |
| Parameters | `int $id` — post ID (0 for non-singular pages) |
| Return type | `int` |
| Applied in | `Plugin::add()` |

```php
add_filter('nginxchampuru_get_post_id', function (int $id): int {
    return $id;
});
```

---

### `nginxchampuru_get_the_url` (filter)

| Item | Value |
|---|---|
| Hook type | `add_filter` |
| Parameters | `string $url` — full current URL including scheme, host, and request URI |
| Return type | `string` |
| Applied in | `Plugin::get_the_url()` |

```php
add_filter('nginxchampuru_get_the_url', function (string $url): string {
    return strtok($url, '?');
});
```

---

### `nginxchampuru_get_reverse_proxy_key` (filter)

| Item | Value |
|---|---|
| Hook type | `add_filter` |
| Parameters | `string $url` — the URL passed to `CacheKey::generate()` |
| Return type | `string` — the cache key (must match Nginx `proxy_cache_key` hashing) |
| Applied in | `CacheKey::generate()` |
| Note | When this filter has listeners, the default MD5 algorithm is skipped entirely |

```php
add_filter('nginxchampuru_get_reverse_proxy_key', function (string $url): string {
    return md5($url);
});
```

---

### `nginxchampuru_get_cache` (filter)

| Item | Value |
|---|---|
| Hook type | `add_filter` |
| Parameters | `string $key`, `string $url` |
| Return type | `array` — array of absolute file paths to delete |
| Applied in | `Plugin::get_cache()` |
| Note | When this filter has listeners, `CacheFileResolver` is bypassed entirely |

```php
add_filter('nginxchampuru_get_cache', function (string $key, string $url): array {
    return ['/var/cache/nginx/' . $key];
}, 10, 2);
```

---

### `nginxchampuru_caching_headers` (filter)

| Item | Value |
|---|---|
| Hook type | `add_filter` |
| Parameters | `array $headers` — associative array, initially `['X-Accel-Expires' => int]` |
| Return type | `array` — header name => value pairs |
| Applied in | `CachingHeaders::template_redirect()` |

```php
add_filter('nginxchampuru_caching_headers', function (array $headers): array {
    $headers['X-Accel-Expires'] = 3600;
    return $headers;
});
```

---

### `nginxchampuru_nocache_headers` (filter)

| Item | Value |
|---|---|
| Hook type | `add_filter` |
| Parameters | `array $headers` — the WordPress `nocache_headers` array with `X-Accel-Expires: 0` added |
| Return type | `array` |
| Applied in | `CachingHeaders::nocache_headers()` |

```php
add_filter('nginxchampuru_nocache_headers', function (array $headers): array {
    return $headers;
});
```

---

### `nginxchampuru_flush_cache` (action)

| Item | Value |
|---|---|
| Hook type | `add_action` |
| Parameters | `string $url` — the URL whose cache is about to be flushed |
| Applied in | `Plugin::flush_this()`, `Plugin::flush_cache()` |

```php
add_action('nginxchampuru_flush_cache', function (string $url): void {
    // Trigger an external CDN purge
});
```

---

## Option Reference

### Single-Site Options (`get_option` / `update_option`)

| Option key | Type | Default | Description |
|---|---|---|---|
| `nginxchampuru-cache_expires` | `array` | `[]` | Expiry seconds keyed by page type DB value (`is_home`, `is_archive`, `is_singular`, `is_feed`, `other`) |
| `nginxchampuru-enable_flush` | `int` (bool) | `0` | Enable cache flush on publish/comment events |
| `nginxchampuru-cache_dir` | `string` | `''` (falls back to network or `/var/cache/nginx`) | Path to Nginx cache directory for this site |
| `nginxchampuru-cache_levels` | `string` | `'1:2'` | Nginx `levels` parameter |
| `nginxchampuru-publish` | `string` | `'almost'` | Flush mode on post publish/update. Values: `none`, `single`, `almost`, `all` |
| `nginxchampuru-comment` | `string` | `'single'` | Flush mode on comment post/status change. Values: `none`, `single`, `almost`, `all` |
| `nginxchampuru-add_last_modified` | `int` (bool) | `0` | Send `Last-Modified` header and meta tag |
| `nginxchampuru-db_version` | `string` | `'0'` | Internal: tracks DB schema migration version |

### Network Options (`get_site_option` / `update_site_option`)

| Option key | Type | Default | Description |
|---|---|---|---|
| `nginxchampuru-network-cache_dir` | `string` | `'/var/cache/nginx'` | Shared cache directory for all sites |
| `nginxchampuru-network-cache_levels` | `string` | `'1:2'` | Shared Nginx levels for all sites |
| `nginxchampuru-network-default_expires` | `array` | `[]` | Default expiry times per page type for all sites |
| `nginxchampuru-network-flush_enabled` | `int` (bool) | `0` | Enable/disable flush across the network |

---

## WP-CLI Command Reference

All commands are under the `nginx` top-level command registered as `wp nginx`.

### `wp nginx flush`

Flush all caches or a specific URL.

| Flag | Type | Description |
|---|---|---|
| `--cache=<url>` | string | URL to flush. When omitted, flushes all caches. |

**Examples:**

```bash
wp nginx flush
wp nginx flush --cache=https://example.com/my-post/
```

**Output:** WP-CLI success message.

---

### `wp nginx list`

List cached URLs.

| Flag | Type | Default | Description |
|---|---|---|---|
| `--format=<format>` | string | `table` | Output format: `table`, `csv`, `json` |

**Examples:**

```bash
wp nginx list
wp nginx list --format=json
wp nginx list --format=csv
```

**Fields:** `cache_id`, `post_type`, `cache_url`, `cache_saved`.

---

## PHP Class Reference

All classes are under the `NginxCacheController\` namespace, mapped to `src/`.

### `NginxCacheController\Core\FlushMode`

Backed enum (`string`). Represents the flush strategy.

| Case | Backing value |
|---|---|
| `FlushMode::None` | `'none'` |
| `FlushMode::Single` | `'single'` |
| `FlushMode::Almost` | `'almost'` |
| `FlushMode::All` | `'all'` |

**Static method:** `FlushMode::fromOption(string $value): self` — safe factory using `tryFrom`, falls back to `None`.

---

### `NginxCacheController\Core\PageType`

Backed enum (`string`). Represents the WordPress page type for cache categorization.

| Case | Backing value |
|---|---|
| `PageType::Home` | `'is_home'` |
| `PageType::Archive` | `'is_archive'` |
| `PageType::Singular` | `'is_singular'` |
| `PageType::Feed` | `'is_feed'` |
| `PageType::Other` | `'other'` |

**Static method:** `PageType::fromWP(): self` — detects type from WordPress conditional tags and applies the `nginxchampuru_get_post_type` filter.

**Method:** `PageType::dbValue(): string` — returns the backing value for DB storage.

---

### `NginxCacheController\Core\CacheConfig`

Immutable value object. All properties are `readonly`.

| Property | Type | Default |
|---|---|---|
| `$cacheDir` | `string` | `'/var/cache/nginx'` |
| `$cacheLevels` | `string` | `'1:2'` |
| `$publishMode` | `FlushMode` | `FlushMode::Almost` |
| `$commentMode` | `FlushMode` | `FlushMode::Single` |
| `$flushEnabled` | `bool` | `false` |
| `$addLastModified` | `bool` | `false` |
| `$expires` | `array` | `[]` |

**Method:** `withExpires(array $expires): self` — returns a new instance with replaced expiry array (immutable update).

**Method:** `maxExpire(): int` — returns the maximum value from `$expires`, or 86400 if empty.

**Method:** `expireFor(string $pageTypeDbValue): int` — returns the expiry for the given page type, or `maxExpire()` as fallback.

---

### `NginxCacheController\Core\CacheKey`

Static utility class.

**Method:** `CacheKey::generate(string $url): string` — returns MD5 of URL, or the result of the `nginxchampuru_get_reverse_proxy_key` filter when listeners exist.

---

### `NginxCacheController\Core\CacheFileResolver`

Static utility class.

**Method:** `CacheFileResolver::resolve(string $key, string $cacheDir, string $cacheLevels): string` — converts a cache key to an absolute file path using the Nginx levels algorithm (reading characters from the end of the hash).

**Method:** `CacheFileResolver::resolveMany(array $keys, string $cacheDir, string $cacheLevels): array` — applies `resolve()` to every key in the array.

---

### `NginxCacheController\Core\Plugin`

Singleton orchestrator. Access via `Plugin::get_instance()`.

Key public methods:

| Method | Return type | Description |
|---|---|---|
| `get_instance()` | `static` | Returns singleton instance |
| `add_hook()` | `void` | Registers all WordPress hooks |
| `is_enable_flush()` | `bool` | True when flush is enabled (always true in WP-CLI) |
| `get_cache_dir()` | `string` | Resolved cache directory |
| `get_cache_levels()` | `string` | Cache levels string |
| `get_flush_method(string $hook)` | `string` | FlushMode backing value for `'publish'` or `'comment'` |
| `get_expire()` | `int` | Expiry seconds for the current page type |
| `get_post_type()` | `string` | PageType backing value for the current page |
| `get_cache_key(?string $url)` | `string` | Cache key for given URL (or current URL) |
| `get_cache(string\|array $key, ?string $url)` | `array` | Array of file paths for given key(s) |
| `get_the_url()` | `string` | Full URL of the current request (with filter) |
| `flush_cache(string $mode, int $id)` | `void` | Flush caches according to mode |
| `flush_this(string $url)` | `void` | Flush the cache for a specific URL |
| `get_cached_objects()` | `array` | All cached URL records within the expiry window |
| `transientExec(string $callback, mixed ...$params)` | `void` | Run a flush callback protected by a transient lock |
| `getStore()` | `CacheStore` | Returns a new CacheStore instance |

---

### `NginxCacheController\Cache\CacheStore`

Handles all database interactions with the `wp_nginxchampuru` table.

| Method | Description |
|---|---|
| `getTable(): string` | Returns the full table name (`$wpdb->prefix . 'nginxchampuru'`) |
| `add(string $key, int $postId, PageType $type, string $url): void` | Upserts a cache record |
| `getCachedObjects(int $maxExpireSeconds): array` | Returns all cached rows within the expiry window |
| `getKeysForFlush(string $mode, int $id, int $maxExpireSeconds): array` | Returns rows to flush for the given mode and post ID |
| `deleteByKey(string $key): void` | Deletes the row with the given cache key |
| `getExpireLimit(int $maxExpireSeconds): string` | Returns the UTC datetime string representing the expiry cutoff |

---

### `NginxCacheController\Cache\FlushCache`

Registers WordPress hooks for automatic cache flushing.

Hooks registered: `template_redirect`, `wp_ajax_flushcache`, `wp_ajax_flushthis`, `publish_future_post`, `save_post`, `comment_post`, `wp_set_comment_status`.

---

### `NginxCacheController\Http\CachingHeaders`

Sends `X-Accel-Expires` headers, manages nonce lifetime, handles comment author cookie prefill, and optionally sends `Last-Modified`.

---

### `NginxCacheController\Admin\AdminPage`

Renders and processes the single-site settings page at **Settings > Nginx Cache**.

---

### `NginxCacheController\Admin\AdminBar`

Adds the **Nginx Cache** admin bar menu with flush buttons based on user capabilities.

---

### `NginxCacheController\Admin\NetworkAdminPage`

Renders the network admin settings page and handles the `flush_all_sites` AJAX action.

---

### `NginxCacheController\Multisite\SiteConfig`

**Static method:** `SiteConfig::resolve(): CacheConfig` — merges `NCC_CACHE_DIR` constant, per-site options, and network options into a resolved `CacheConfig`.

---

### `NginxCacheController\Multisite\NetworkManager`

**Method:** `flushAllSites(): void` — iterates all sites via `switch_to_blog` and flushes each.

**Method:** `createTableForSite(int $blogId): void` — provisions the DB table for a newly created site.

---

### `NginxCacheController\Cli\NginxCommand`

Extends `WP_CLI_Command`. Provides `flush` and `list` subcommands under `wp nginx`.

---

### `NginxCacheController\Migration\Migrator`

Runs incremental schema migrations on activation and version upgrades.

Migration versions applied in order: `1.1.5` (add `cache_url` column), `1.2.1` (add `cache_saved` column and indexes), `1.4.2` (add user capabilities).

---

## Constants Reference

| Constant | Defined in | Description |
|---|---|---|
| `NGINX_CHAMPURU_FILE` | `nginx-champuru.php` | Absolute path to the main plugin file |
| `NGINX_CACHE_CONTROLER_BASE_NAME` | `nginx-champuru.php` | Plugin basename (`plugin-dir/nginx-champuru.php`) |
| `NCC_CACHE_DIR` | `wp-config.php` (user-defined) | Override the Nginx cache directory; must point to an existing path; takes priority over all options |
