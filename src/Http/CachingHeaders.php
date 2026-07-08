<?php
// src/Http/CachingHeaders.php
declare(strict_types=1);

namespace NginxCacheController\Http;

use NginxCacheController\Core\Plugin;

final class CachingHeaders
{
    private const WP_CRON_EXP = 60;

    private readonly string $lastModified;

    public function __construct()
    {
        $this->lastModified = gmdate('D, d M Y H:i:s', time()) . ' GMT';
    }

    public function add_hook(): void
    {
        add_action('wp',                [$this, 'wp']);
        add_action('template_redirect', [$this, 'template_redirect'], 9999);
        add_action('wp_enqueue_scripts', [$this, 'wp_enqueue_scripts']);
        add_filter('wp_get_current_commenter', [$this, 'wp_get_current_commenter'], 9999);
        add_filter('got_rewrite',       '__return_true');
        add_filter('pre_comment_user_ip', [$this, 'pre_comment_user_ip']);
        add_filter('nocache_headers',   [$this, 'nocache_headers']);
        add_filter('nonce_life',        [$this, 'nonce_life']);

        if (!is_admin()) {
            add_action('template_redirect', [$this, 'send_http_header_last_modified']);
            add_action('wp_head',           [$this, 'last_modified_meta_tag']);
        }

        add_action('plugins_loaded', [$this, 'wp_cron_caching']);
    }

    public function wp(): void
    {
        global $post;
        if (isset($post) && is_singular() && post_password_required($post->ID)) {
            nocache_headers();
        }
    }

    public function template_redirect(): void
    {
        $plugin  = Plugin::get_instance();
        $expire  = $plugin->get_expire();
        $headers = apply_filters('nginxchampuru_caching_headers', ['X-Accel-Expires' => (int) $expire]);

        foreach ($headers as $name => $value) {
            header($name . ': ' . (int) $value);
        }
    }

    public function nocache_headers(array $headers): array
    {
        $headers['X-Accel-Expires'] = 0;
        return (array) apply_filters('nginxchampuru_nocache_headers', $headers);
    }

    public function nonce_life(int|float $life): int|float
    {
        $expires = get_option('nginxchampuru-cache_expires', [$life]);
        $max     = is_array($expires) && !empty($expires) ? (int) max($expires) : 0;
        return $max > $life ? $max : $life;
    }

    public function pre_comment_user_ip(): string
    {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) && is_string($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts     = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $candidate = trim($parts[0]);
            // The header is client-supplied; only accept a syntactically valid IP.
            if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                return $candidate;
            }
        }
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }

    public function wp_get_current_commenter(array $commenter): array
    {
        return ['comment_author' => '', 'comment_author_email' => '', 'comment_author_url' => ''];
    }

    public function wp_enqueue_scripts(): void
    {
        if (is_user_logged_in()) {
            return;
        }
        if (is_singular() && comments_open()) {
            wp_enqueue_script('jquery');
            wp_enqueue_script(
                'js.cookie',
                plugins_url('js/js.cookie.js', \NGINX_CHAMPURU_FILE),
                ['jquery'],
                '2.2.0',
                true,
            );
            add_action('wp_print_footer_scripts', [$this, 'wp_print_footer_scripts_admin_ajax']);
        }
        if ($this->isFuturePost() && (!defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON)) {
            wp_enqueue_script('jquery');
            add_action('wp_print_footer_scripts', [$this, 'wp_print_footer_scripts_wp_cron']);
        }
    }

    public function wp_print_footer_scripts_admin_ajax(): void
    {
        $js = sprintf(
            '<script>(function($){$("#author").val(Cookies.get("comment_author_%1$s"));'
            . '$("#email").val(Cookies.get("comment_author_email_%1$s"));'
            . '$("#url").val(Cookies.get("comment_author_url_%1$s"));})(jQuery);</script>',
            COOKIEHASH,
        );
        echo (string) apply_filters('wp_print_footer_scripts_admin_ajax', $js);
    }

    public function wp_print_footer_scripts_wp_cron(): void
    {
        $js = sprintf(
            '<script>(function($){$.get("%s");})(jQuery);</script>',
            esc_url(site_url('wp-cron.php')),
        );
        echo (string) apply_filters('wp_print_footer_scripts_wp_cron', $js);
    }

    public function wp_cron_caching(): void
    {
        if (defined('DOING_CRON') && DOING_CRON) {
            header('X-Accel-Expires: ' . self::WP_CRON_EXP);
        }
        header('X-Cached: ' . gmdate('D, d M Y H:i:s', time()) . ' GMT');
    }

    public function send_http_header_last_modified(): void
    {
        if ($this->shouldSendLastModified()) {
            header("Last-Modified: {$this->lastModified}");
        }
    }

    public function last_modified_meta_tag(): void
    {
        if (!is_feed() && $this->shouldSendLastModified()) {
            echo '<meta http-equiv="Last-Modified" content="' . esc_attr($this->lastModified) . '" />' . "\n";
        }
    }

    private function shouldSendLastModified(): bool
    {
        return function_exists('is_user_logged_in')
            && !is_user_logged_in()
            && Plugin::get_instance()->add_last_modified();
    }

    private function isFuturePost(): bool
    {
        $cron = get_option('cron', []);
        foreach ((array) $cron as $jobs) {
            if (is_array($jobs) && array_key_exists('publish_future_post', $jobs)) {
                return true;
            }
        }
        return false;
    }
}
