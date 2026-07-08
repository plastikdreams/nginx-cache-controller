<?php
// src/Admin/AdminPage.php
declare(strict_types=1);

namespace NginxCacheController\Admin;

use NginxCacheController\Core\Plugin;

final class AdminPage
{
    private readonly array $defaultCacheParams;
    private readonly array $methods;

    public function __construct()
    {
        $this->defaultCacheParams = [
            'is_home'     => __('Home', 'nginxchampuru'),
            'is_archive'  => __('Archives', 'nginxchampuru'),
            'is_singular' => __('Singular', 'nginxchampuru'),
            'is_feed'     => __('Feed', 'nginxchampuru'),
            'other'       => __('Other', 'nginxchampuru'),
        ];

        $this->methods = [
            'none'   => __('None', 'nginxchampuru'),
            'all'    => __('Flush All Caches.', 'nginxchampuru'),
            'almost' => __('Flush all caches except the ones of the current page and single post / page.', 'nginxchampuru'),
            'single' => __('Flush current page only.', 'nginxchampuru'),
        ];
    }

    public function add_hook(): void
    {
        add_action('admin_menu',      [$this, 'admin_menu']);
        add_filter('plugin_row_meta', [$this, 'plugin_row_meta'], 10, 2);
    }

    public function admin_menu(): void
    {
        $hook = add_menu_page(
            'Nginx Cache',
            'Nginx Cache',
            'manage_options',
            'nginx-champuru',
            [$this, 'admin_panel'],
            'none',
            '3',
        );

        add_action('admin_enqueue_scripts',       [$this, 'admin_menu_styles']);
        add_action('admin_print_styles-' . $hook, [$this, 'admin_styles']);
        // load-{$hook} fires before any output, so wp_safe_redirect() still works.
        add_action('load-' . $hook,               [$this, 'admin_head']);
    }

    public function admin_head(): void
    {
        if (!isset($_POST['nonce']) || !is_string($_POST['nonce'])
            || !wp_verify_nonce($_POST['nonce'], 'nginxchampuru-optionsave')
        ) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }

        $plugin = Plugin::get_instance();
        $plugin->activation();

        $expires = [];
        foreach (array_keys($this->defaultCacheParams) as $key) {
            $expires[$key] = isset($_POST['expires'][$key]) ? (int) $_POST['expires'][$key] : 0;
        }

        update_option('nginxchampuru-cache_expires',    $expires);
        update_option('nginxchampuru-enable_flush',     (int) ($_POST['enable_flush'] ?? 0));
        update_option('nginxchampuru-cache_dir',        sanitize_text_field($_POST['cache_dir'] ?? ''));
        update_option('nginxchampuru-cache_levels',     sanitize_text_field($_POST['cache_levels'] ?? '1:2'));
        update_option('nginxchampuru-publish',          sanitize_key($_POST['publish'] ?? 'almost'));
        update_option('nginxchampuru-comment',          sanitize_key($_POST['comment'] ?? 'single'));
        update_option('nginxchampuru-add_last_modified', (int) ($_POST['add_last_modified'] ?? 0));

        wp_safe_redirect(admin_url('admin.php?page=nginx-champuru&message=true'));
        exit;
    }

    public function admin_panel(): void
    {
        $plugin             = Plugin::get_instance();
        $defaultCacheParams = $this->defaultCacheParams;
        $methods            = $this->methods;
        echo '<div class="wrap">';
        require __DIR__ . '/views/admin-panel.php';
        echo '</div>';
    }

    public function admin_styles(): void
    {
        $plugin = Plugin::get_instance();
        wp_enqueue_style(
            'nginxchampuru',
            $plugin->get_plugin_url() . '/css/admin.min.css',
            [],
            (string) filemtime($plugin->get_plugin_dir() . '/css/admin.min.css'),
        );
    }

    public function admin_menu_styles(): void
    {
        $plugin = Plugin::get_instance();
        wp_enqueue_style(
            'nginxchampuru-menu',
            $plugin->get_plugin_url() . '/css/menu.css',
            [],
            (string) filemtime($plugin->get_plugin_dir() . '/css/menu.css'),
        );
    }

    public function plugin_row_meta(array $links, string $file): array
    {
        if (defined('NGINX_CACHE_CONTROLER_BASE_NAME') && \NGINX_CACHE_CONTROLER_BASE_NAME === $file) {
            $links[] = sprintf(
                '<a href="%s">%s</a>',
                esc_url(__('http://wpbooster.net/', 'nginxchampuru')),
                esc_html(__('Make WordPress Site Load Faster', 'nginxchampuru')),
            );
        }
        return $links;
    }
}
