# Nginx Cache Controller — Usage Guide

## Single-Site Admin Panel

Go to **Settings > Nginx Cache** in the WordPress admin panel.

### Enable Cache Flush

Check **Enable cache flush** to activate automatic flushing on publish and comment events. When unchecked, the plugin still sends `X-Accel-Expires` headers but does not delete cache files.

### Cache Directory

The path where Nginx stores cache files. Must match the `proxy_cache_path` directive in your Nginx configuration. Default: `/var/cache/nginx`.

### Cache Levels

The directory depth structure used by Nginx, matching the `levels` parameter of `proxy_cache_path`. Default: `1:2`. Change this only if your Nginx config uses a different value.

### Cache Expiry

Set expiry times in seconds for each page type:

| Page type | Description |
|---|---|
| Home | The blog home page (`is_home()`) |
| Archives | Category, tag, date, and author archive pages (`is_archive()`) |
| Singular | Single posts, pages, and custom post types (`is_singular()`) |
| Feed | RSS and Atom feeds (`is_feed()`) |
| Other | All other pages |

Setting a value of `0` disables caching for that page type.

### Flush Mode on Publish

Controls which caches are flushed when a post is published or updated:

| Mode | Effect |
|---|---|
| None | No cache flushed |
| Flush current page only | Flush the post's own cache and all feed caches |
| Flush all except current page | Flush home, archives, feeds, other, and this post; leave other single posts untouched |
| Flush all caches | Flush every cached URL |

Default: **Flush all except current page**.

### Flush Mode on Comment

Controls which caches are flushed when a comment is posted or its status changes:

Default: **Flush current page only**.

### Add Last-Modified Header

When enabled, the plugin sends a `Last-Modified` HTTP header and a `<meta http-equiv="Last-Modified">` tag to non-logged-in visitors. Requires **Enable cache flush** to be on.

## Network Admin Panel (Multisite)

Go to **Network Admin > Settings > Nginx Cache** in a WordPress multisite installation.

Network settings apply to all sites in the network unless a site overrides them.

### Network Cache Directory

The shared Nginx cache directory. Individual sites can override this with their own **Cache Directory** setting in the single-site admin panel.

### Network Cache Levels

The `levels` value applied to all sites.

### Network Flush Enabled

Enable or disable cache flush at the network level.

### Network Default Expiry

Default expiry times per page type. Individual sites can set their own expiry values.

## Admin Bar

The plugin adds an **Nginx Cache** menu to the WordPress admin bar when **Enable cache flush** is on.

| Button | Required capability | Availability |
|---|---|---|
| Flush All Caches | `flush_cache_all` | Admin bar on all pages |
| Flush This Page Cache | `flush_cache_single` | Admin bar on front-end pages only (not in /wp-admin/) |
| Flush All Sites | `manage_network` | Admin bar on multisite, network admins only |

Capability assignments set during plugin activation:

| Role | Capabilities |
|---|---|
| Administrator | `flush_cache_single`, `flush_cache_all` |
| Editor | `flush_cache_single`, `flush_cache_all` |
| Author | `flush_cache_single` |

## WP-CLI Commands

### Flush all caches

```bash
wp nginx flush
```

Deletes all cache files recorded in the database within the current max-expire window.

### Flush a specific URL

```bash
wp nginx flush --cache=https://example.com/my-post/
```

Deletes the cache file for the given URL. If the URL corresponds to a post, the single-flush logic is applied (also flushes feeds).

### List cached URLs

```bash
wp nginx list
```

Displays a table of cached URLs with their cache ID, page type, URL, and save time.

```bash
wp nginx list --format=json
wp nginx list --format=csv
```

The `--format` flag supports `table` (default), `json`, and `csv`.

### Help

```bash
wp help nginx
wp help nginx flush
wp help nginx list
```

## Custom Constant: NCC_CACHE_DIR

Define `NCC_CACHE_DIR` in `wp-config.php` to override the cache directory for all sites. This constant takes the highest priority and overrides both the network option and any per-site option, but only when the path exists on disk.

```php
define('NCC_CACHE_DIR', '/mnt/fast-cache/nginx');
```

## Filter Hooks

### `nginxchampuru_get_post_type`

Override the detected page type. Receives the current page type string and must return a valid page type string.

```php
add_filter('nginxchampuru_get_post_type', function (string $type): string {
    // Treat WooCommerce shop pages as archives
    if (function_exists('is_shop') && is_shop()) {
        return 'is_archive';
    }
    return $type;
});
```

### `nginxchampuru_get_post_id`

Override the post ID recorded in the cache database. Return `0` to record no post ID.

```php
add_filter('nginxchampuru_get_post_id', function (int $id): int {
    return $id; // or return a different ID
});
```

### `nginxchampuru_get_the_url`

Override the URL used for cache key generation. Useful for normalizing URLs (removing trailing slashes, query strings, etc.).

```php
add_filter('nginxchampuru_get_the_url', function (string $url): string {
    return strtok($url, '?'); // strip query string from cache key
});
```

### `nginxchampuru_get_reverse_proxy_key`

Completely replace the cache key algorithm. The filter receives the URL and must return the key string that Nginx uses. Use this when your `proxy_cache_key` Nginx directive uses a different value than `$scheme://$host$request_uri`.

```php
add_filter('nginxchampuru_get_reverse_proxy_key', function (string $url): string {
    return md5('custom-prefix-' . $url);
});
```

### `nginxchampuru_get_cache`

Override cache file path resolution entirely. Receives the cache key string and the URL. Must return an array of file path strings.

```php
add_filter('nginxchampuru_get_cache', function (string $key, string $url): array {
    return ['/custom/cache/path/' . $key];
}, 10, 2);
```

### `nginxchampuru_caching_headers`

Modify the `X-Accel-Expires` headers sent on cacheable responses. Receives an array `['X-Accel-Expires' => int]` and must return an array of header name => value pairs.

```php
add_filter('nginxchampuru_caching_headers', function (array $headers): array {
    if (is_user_logged_in()) {
        $headers['X-Accel-Expires'] = 0;
    }
    return $headers;
});
```

### `nginxchampuru_nocache_headers`

Modify the headers array sent when caching is disabled (password-protected posts, etc.). Receives and returns an array of header name => value pairs.

```php
add_filter('nginxchampuru_nocache_headers', function (array $headers): array {
    $headers['Cache-Control'] = 'no-store';
    return $headers;
});
```

### `nginxchampuru_flush_cache` (action)

Fires just before a specific URL's cache file is deleted. Useful for triggering additional purge mechanisms (CDN purge, Varnish purge, etc.).

```php
add_action('nginxchampuru_flush_cache', function (string $url): void {
    // Purge from a CDN
    my_cdn_purge($url);
});
```

## Multisite Setup Guide

1. **Network activate** the plugin from **Network Admin > Plugins**.
2. Open **Network Admin > Settings > Nginx Cache** and configure the shared cache directory and cache levels to match your Nginx config.
3. Enable **Network Flush Enabled** to allow flush operations across the network.
4. Individual sites can go to **Settings > Nginx Cache** to set per-site expiry times and flush modes. They can also override the cache directory if needed.
5. To flush all sites at once, click **Nginx Cache > Flush All Sites** in the admin bar (available to network administrators only).
6. When a new site is created, the `wpmu_new_blog` action triggers `NetworkManager::createTableForSite()` to provision the site-specific database table automatically.
