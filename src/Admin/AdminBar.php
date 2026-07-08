<?php
// src/Admin/AdminBar.php
declare(strict_types=1);

namespace NginxCacheController\Admin;

use NginxCacheController\Core\Plugin;

final class AdminBar
{
    public function add_hook(): void
    {
        add_action('admin_bar_menu', [$this, 'admin_bar_menu'], 9999);
    }

    public function admin_bar_menu(\WP_Admin_Bar $bar): void
    {
        $plugin = Plugin::get_instance();
        if (!$plugin->is_enable_flush()) {
            return;
        }

        $canSingle = current_user_can('flush_cache_single');
        $canAll    = current_user_can('flush_cache_all');
        $canNet    = is_multisite() && current_user_can('manage_network');

        if (!$canSingle && !$canAll) {
            return;
        }

        $bar->add_menu(['id' => 'nginxchampuru', 'title' => 'Nginx Cache', 'href' => false]);

        if ($canAll) {
            $bar->add_menu([
                'parent' => 'nginxchampuru',
                'id'     => 'clearcache',
                'title'  => __('Flush All Caches', 'nginxchampuru'),
                'href'   => $this->getFlushAllUrl(),
            ]);
        }

        if ($canSingle && !is_admin()) {
            $bar->add_menu([
                'parent' => 'nginxchampuru',
                'id'     => 'flushcache',
                'title'  => __('Flush This Page Cache', 'nginxchampuru'),
                'href'   => $this->getFlushThisUrl(),
            ]);
        }

        if ($canNet) {
            $bar->add_menu([
                'parent' => 'nginxchampuru',
                'id'     => 'flushallsites',
                'title'  => __('Flush All Sites', 'nginxchampuru'),
                'href'   => $this->getFlushAllSitesUrl(),
            ]);
        }
    }

    private function getFlushAllUrl(): string
    {
        return admin_url(sprintf(
            '/admin-ajax.php?action=flushcache&redirect_to=%s&nonce=%s',
            urlencode($_SERVER['REQUEST_URI'] ?? '/'),
            wp_create_nonce('flushcache'),
        ));
    }

    private function getFlushThisUrl(): string
    {
        $plugin = Plugin::get_instance();
        return admin_url(sprintf(
            '/admin-ajax.php?action=flushthis&redirect_to=%s&nonce=%s',
            urlencode(esc_url($plugin->get_the_url())),
            wp_create_nonce('flushthis'),
        ));
    }

    private function getFlushAllSitesUrl(): string
    {
        return network_admin_url(sprintf(
            '/admin-ajax.php?action=flush_all_sites&nonce=%s&redirect_to=%s',
            wp_create_nonce('flush_all_sites'),
            urlencode($_SERVER['REQUEST_URI'] ?? '/'),
        ));
    }
}
