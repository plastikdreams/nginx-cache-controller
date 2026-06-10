# Nginx Cache Controller

A WordPress plugin that controls Nginx reverse proxy cache by sending `X-Accel-Expires` headers, recording cached URLs in a database table, and flushing cache files on publish and comment events. Version 4.0.0 is a major rewrite with full PHP 8.5 compatibility and WordPress multisite support.

## What's New in v4.0.0

- **PHP 8.5 full compatibility** — uses enums, readonly properties, match expressions, constructor property promotion, and union types throughout the codebase.
- **WordPress multisite support (Level C)** — network-wide settings in Network Admin, per-site overrides, and cross-site flush from the admin bar.
- **PSR-4 autoloading** — namespace `NginxCacheController\` mapped to `src/` via `spl_autoload_register`; no Composer dependency required at runtime.
- **Backward compatibility preserved** — all filter/action names, option names, and WP-CLI commands are unchanged from v3.x. A `class_alias` keeps the legacy `NginxChampuru` class name working.

## Requirements

| Requirement | Minimum version |
|---|---|
| PHP | 8.1 |
| WordPress | 5.0 |
| Web server | Nginx with `proxy_cache` or `fastcgi_cache` configured |
| MySQL | 5.7 / MariaDB 10.3 |

> PHP 8.5 features are used in the source; PHP 8.1 is the practical minimum because PHP 8.5 is backward compatible for running code compiled under 8.1.

## Quick Start

### 1. Install the plugin

Upload the plugin directory to `wp-content/plugins/` and activate it from **Plugins > Installed Plugins**, or use WP-CLI:

```bash
wp plugin activate nginx-cache-controller
```

### 2. Configure Nginx

Allow `X-Accel-Expires` to pass through FastCGI:

```nginx
location ~ \.php$ {
    include        /etc/nginx/fastcgi_params;
    fastcgi_pass   unix:/tmp/php-fpm.sock;
    fastcgi_index  index.php;
    fastcgi_param  SCRIPT_FILENAME  $vhost_root/$fastcgi_script_name;
    fastcgi_pass_header "X-Accel-Redirect";
    fastcgi_pass_header "X-Accel-Expires";
}
```

Set up the cache proxy:

```nginx
proxy_cache_path  /var/cache/nginx levels=1:2 keys_zone=czone:4m max_size=50m inactive=120m;
proxy_cache_key   "$scheme://$host$request_uri";
```

### 3. Configure the plugin

Go to **Settings > Nginx Cache** in the WordPress admin panel and:

1. Enable cache flush.
2. Set the cache directory (default: `/var/cache/nginx`).
3. Set cache levels to match your Nginx config (default: `1:2`).
4. Configure expiry times per page type.
5. Choose flush modes for publish and comment events.

## Documentation

| File | Contents |
|---|---|
| [SPECIFICATIONS.md](SPECIFICATIONS.md) | Architecture, PHP 8.5 features, multisite details, cache key algorithm |
| [USAGE.md](USAGE.md) | Admin panel guide, WP-CLI, filter hooks, multisite setup |
| [CHANGES.md](CHANGES.md) | Full changelog from v0.1.0 to v4.0.0 |
| [REFERENCE.md](REFERENCE.md) | Complete hook, option, WP-CLI, and class reference |

## Contributors

- [miyauchi](http://profiles.wordpress.org/miyauchi/)
- [wokamoto](http://profiles.wordpress.org/wokamoto/)
- [gatespace](http://profiles.wordpress.org/gatespace/)
- [Ninjax Team](http://ninjax.cc/)
- Supported by [Amimoto](https://amimoto-ami.com/) / [DigitalCube](https://digitalcube.jp/)
