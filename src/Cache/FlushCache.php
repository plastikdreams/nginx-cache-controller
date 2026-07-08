<?php
// src/Cache/FlushCache.php
declare(strict_types=1);

namespace NginxCacheController\Cache;

use NginxCacheController\Core\Plugin;

final class FlushCache
{
    public function add_hook(): void
    {
        add_action('template_redirect',      [$this, 'template_redirect'], 0);
        add_action('wp_ajax_flushcache',     [$this, 'wp_ajax_flushcache']);
        add_action('wp_ajax_flushthis',      [$this, 'wp_ajax_flushthis']);
        add_action('publish_future_post',    [$this, 'flush_by_post']);
        add_action('save_post',              [$this, 'flush_by_post']);
        add_action('comment_post',           [$this, 'flush_by_comment']);
        add_action('wp_set_comment_status',  [$this, 'flush_by_comment']);
    }

    /** @return string[] */
    public function getFlushStatuses(): array
    {
        return ['publish', 'inherit'];
    }

    public function template_redirect(): void
    {
        if (!is_404()) {
            Plugin::get_instance()->add();
        }
    }

    public function flush_by_post(int $id): void
    {
        $post = get_post($id);
        if (!($post instanceof \WP_Post) || !in_array($post->post_status, $this->getFlushStatuses(), true)) {
            return;
        }

        $plugin = Plugin::get_instance();
        $mode   = $plugin->get_flush_method('publish');
        $this->flush_caches($mode, $id);
    }

    public function flush_by_comment(int $cid): void
    {
        $plugin  = Plugin::get_instance();
        $comment = get_comment($cid);
        if (!($comment instanceof \WP_Comment)) {
            return;
        }
        $mode = $plugin->get_flush_method('comment');
        $this->flush_caches($mode, (int) $comment->comment_post_ID);
    }

    public function flush_caches(string $mode, int $id = 0): void
    {
        $plugin = Plugin::get_instance();
        if (!$plugin->is_enable_flush() || $mode === 'none') {
            return;
        }
        $plugin->transientExec('flush_cache', $mode, $id);
    }

    public function wp_ajax_flushthis(): never
    {
        if (!isset($_GET['nonce']) || !is_string($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'flushthis')) {
            wp_die('Security check');
        }
        if (!current_user_can('flush_cache_single')) {
            wp_die('Permission denied.');
        }

        $redirect = $_GET['redirect_to'] ?? '';
        $url      = esc_url_raw(is_string($redirect) ? $redirect : '');
        Plugin::get_instance()->transientExec('flush_this', $url);
        wp_safe_redirect($url);
        exit;
    }

    public function wp_ajax_flushcache(): never
    {
        if (!isset($_GET['nonce']) || !is_string($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'flushcache')) {
            wp_die('Security check');
        }
        if (!current_user_can('flush_cache_all')) {
            wp_die('Permission denied.');
        }

        Plugin::get_instance()->transientExec('flush_cache', 'all', 0);
        $redirect = $_GET['redirect_to'] ?? '';
        wp_safe_redirect(esc_url_raw(is_string($redirect) && $redirect !== '' ? $redirect : admin_url()));
        exit;
    }
}
