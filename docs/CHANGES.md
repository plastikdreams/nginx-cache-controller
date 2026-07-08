# Nginx Cache Controller — Changelog

## v4.0.0

- **PHP 8.5 full compatibility** — codebase rewritten using backed enums (`FlushMode`, `PageType`), readonly constructor property promotion (`CacheConfig`), match expressions, union types, and `declare(strict_types=1)` throughout.
- **WordPress multisite support (Level C)** — network-wide settings via `get_site_option` / `update_site_option`; per-site overrides via `get_option`; cross-site flush using `switch_to_blog`; `NetworkAdminPage` and `NetworkManager` classes added.
- **PSR-4 autoloading** — namespace `NginxCacheController\` mapped to `src/` directory via `spl_autoload_register` in the bootstrap file. No Composer dependency required at runtime.
- **`class_alias` backward compatibility** — `class_alias('NginxCacheController\Core\Plugin', 'NginxChampuru')` preserves legacy code that references the `NginxChampuru` class directly.
- **Architecture** — split into `Core/`, `Http/`, `Cache/`, `Admin/`, `Multisite/`, `Cli/`, and `Migration/` namespaces under `src/`.
- **Test coverage** — 147 tests with 87.28% line coverage.
- All filter/action names, option names, and WP-CLI commands unchanged from v3.x.

## v3.3.4

- Tested with WordPress 6.1.1.

## v3.3.1

- Bug fix for PHP 7.2.x compatibility.

## v3.2.0

- Bug fix for PHP 7.x compatibility.
- Bug fix for WP-CLI.

## v3.1.1

- Tested up to WordPress 4.1.

## v3.1.0

- Added filter for WP-API support.

## v3.0.0

- `wp nginx list` subcommand now supports CSV and JSON output formats.

## v2.9.0

- Added feed cache features.

## v2.8.0

- Do not load `wp-cron.php` when `DISABLE_WP_CRON` is defined.

## v2.7.0

- Internal improvements.

## v2.6.0

- Refactoring.

## v2.5.0

- Increased priority on the `template_redirect` hook.

## v2.4.0

- Bug fix: SQL failure at RDS on AWS.

## v2.3.0

- Bug fix: menu not shown when `DISALLOW_FILE_MODS` is enabled.

## v2.2.1

- Added Vietnamese (vi) language translation.

## v2.2.0

- Added Grunt build tooling.
- Updated admin interface.

## v2.1.0

- Tested up to WordPress 3.8.

## v2.0.0

- Bug fixes.

## v1.9.0

- Added filter `nginxchampuru_db_cached_url`.

## v1.8.0

- Added WP-CLI support.

## v1.7.0

- Fixed problem when redirecting after cache clear.
- Added filter hook for HTTP response headers.

## v1.6.1

- Fixed bug on SSL.

## v1.2.0

- Fixed large-site timeout issues when too many URLs are cached.

## v0.1.0

- Initial release.
