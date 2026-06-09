<?php
// src/Multisite/NetworkManager.php
declare(strict_types=1);

namespace NginxCacheController\Multisite;

use NginxCacheController\Core\Plugin;

final class NetworkManager
{
    public function __construct(private readonly ?Plugin $plugin = null) {}

    public function flushAllSites(): void
    {
        if (!is_multisite()) {
            return;
        }

        $plugin = $this->plugin ?? Plugin::get_instance();
        $sites  = get_sites(['number' => 0]);

        foreach ($sites as $site) {
            switch_to_blog((int) $site->blog_id);
            if ($plugin->is_enable_flush()) {
                $plugin->transientExec('flush_cache', 'all', 0);
            }
            restore_current_blog();
        }
    }

    public function createTableForSite(int $blogId): void
    {
        switch_to_blog($blogId);
        Plugin::get_instance()->activation();
        restore_current_blog();
    }
}
