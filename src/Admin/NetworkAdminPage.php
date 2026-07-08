<?php
// src/Admin/NetworkAdminPage.php
declare(strict_types=1);

namespace NginxCacheController\Admin;

use NginxCacheController\Multisite\NetworkManager;

final class NetworkAdminPage
{
    public function add_hook(): void
    {
        add_action('network_admin_menu',         [$this, 'network_admin_menu']);
        add_action('wp_ajax_flush_all_sites',    [$this, 'ajax_flush_all_sites']);
    }

    public function network_admin_menu(): void
    {
        $hook = add_menu_page(
            'Nginx Cache',
            'Nginx Cache',
            'manage_network',
            'nginx-champuru-network',
            [$this, 'network_admin_panel'],
            'none',
            '3',
        );
        // load-{$hook} fires before any output, so wp_safe_redirect() still works.
        add_action('load-' . $hook, [$this, 'admin_head']);
    }

    public function admin_head(): void
    {
        if (!isset($_POST['nonce']) || !is_string($_POST['nonce'])
            || !wp_verify_nonce($_POST['nonce'], 'nginxchampuru-network-optionsave')
        ) {
            return;
        }
        if (!current_user_can('manage_network')) {
            return;
        }

        update_site_option('nginxchampuru-network-cache_dir',       sanitize_text_field($_POST['cache_dir']    ?? '/var/cache/nginx'));
        update_site_option('nginxchampuru-network-cache_levels',    sanitize_text_field($_POST['cache_levels'] ?? '1:2'));
        update_site_option('nginxchampuru-network-flush_enabled',   (int) ($_POST['network_flush_enabled'] ?? 0));

        $expires = [];
        foreach (['is_home', 'is_archive', 'is_singular', 'is_feed', 'other'] as $key) {
            $expires[$key] = isset($_POST['expires'][$key]) ? (int) $_POST['expires'][$key] : 0;
        }
        update_site_option('nginxchampuru-network-default_expires', $expires);

        wp_safe_redirect(network_admin_url('admin.php?page=nginx-champuru-network&message=true'));
        exit;
    }

    public function network_admin_panel(): void
    {
        echo '<div class="wrap">';
        require __DIR__ . '/views/network-admin-panel.php';
        echo '</div>';
    }

    public function ajax_flush_all_sites(): never
    {
        if (!isset($_GET['nonce']) || !is_string($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'flush_all_sites')) {
            wp_die('Security check');
        }
        if (!current_user_can('manage_network')) {
            wp_die('Permission denied.');
        }

        (new NetworkManager())->flushAllSites();
        $redirect = $_GET['redirect_to'] ?? '';
        wp_safe_redirect(esc_url_raw(is_string($redirect) && $redirect !== '' ? $redirect : network_admin_url()));
        exit;
    }
}
