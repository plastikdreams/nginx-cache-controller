<?php
// src/Cli/NginxCommand.php
declare(strict_types=1);

namespace NginxCacheController\Cli;

use NginxCacheController\Core\Plugin;

/**
 * Manages Nginx reverse proxy cache.
 */
final class NginxCommand extends \WP_CLI_Command
{
    /**
     * Flushes the Nginx cache.
     *
     * ## OPTIONS
     *
     * [--cache=<url>]
     * : URL of specific page to flush. If omitted, flushes all caches.
     *
     * ## EXAMPLES
     *
     *     wp nginx flush
     *     wp nginx flush --cache=https://example.com/my-post/
     *
     * @when after_wp_load
     */
    public function flush(array $args, array $assocArgs): void
    {
        $plugin = Plugin::get_instance();

        if (isset($assocArgs['cache'])) {
            $url = esc_url_raw($assocArgs['cache']);
            $plugin->flush_this($url);
            \WP_CLI::success("Flushed cache for: {$url}");
        } else {
            $plugin->flush_cache('all', 0);
            \WP_CLI::success('Flushed all caches.');
        }
    }

    /**
     * Lists cached URLs.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format. Options: table, csv, json. Default: table.
     *
     * ## EXAMPLES
     *
     *     wp nginx list
     *     wp nginx list --format=json
     *
     * @when after_wp_load
     */
    public function list(array $args, array $assocArgs): void
    {
        $plugin  = Plugin::get_instance();
        $objects = $plugin->get_cached_objects();
        $format  = $assocArgs['format'] ?? 'table';

        $items = array_map(static fn(object $o) => [
            'cache_id'    => $o->cache_id,
            'post_type'   => $o->post_type,
            'cache_url'   => $o->cache_url,
            'cache_saved' => $o->cache_saved,
        ], $objects);

        \WP_CLI\Utils\format_items($format, $items, ['cache_id', 'post_type', 'cache_url', 'cache_saved']);
    }
}
