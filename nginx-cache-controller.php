<?php
/*
Plugin Name: Nginx Cache Controller
Author: Digitalcube
Plugin URI: https://github.com/megumiteam/nginx-cache-controller
Description: Plugin for Nginx Reverse Proxy
Version: 4.0.0
Author URI: https://amimoto-ami.com/
Domain Path: /languages
Text Domain: nginxchampuru
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// PSR-4 autoloader for NginxCacheController\ -> src/
spl_autoload_register( function ( $class ) {
    $prefix   = 'NginxCacheController\\';
    $base_dir = __DIR__ . '/src/';

    $len = strlen( $prefix );
    if ( strncmp( $prefix, $class, $len ) !== 0 ) {
        return;
    }

    $relative_class = substr( $class, $len );
    $file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

    if ( file_exists( $file ) ) {
        require $file;
    }
} );

// Backward-compatibility alias
class_alias( 'NginxCacheController\\Core\\Plugin', 'NginxChampuru' );

// Constants
define( 'NGINX_CHAMPURU_FILE',            __FILE__ );
define( 'NGINX_CACHE_CONTROLER_URL',      plugins_url( '', __FILE__ ) );
define( 'NGINX_CACHE_CONTROLER_BASE_NAME', plugin_basename( __FILE__ ) );

// Activation / deactivation hooks
register_activation_hook( __FILE__, function () {
    NginxCacheController\Core\Plugin::get_instance()->activation();
} );

register_deactivation_hook( __FILE__, function () {
    // No specific deactivation logic required at this time.
} );

// Bootstrap on plugins_loaded.
// Priority 1: Plugin::add_hook() and CachingHeaders::add_hook() register their own
// 'plugins_loaded' callbacks at the default priority (10). Callbacks added to the
// priority currently being executed never run in the same request, so the bootstrap
// must run at an earlier priority than the callbacks it registers.
add_action( 'plugins_loaded', function () {
    NginxCacheController\Core\Plugin::get_instance()->add_hook();
    ( new NginxCacheController\Cache\FlushCache() )->add_hook();
    ( new NginxCacheController\Http\CachingHeaders() )->add_hook();
    // AdminBar renders on the frontend for logged-in users, so it must be
    // registered outside the is_admin() gate.
    ( new NginxCacheController\Admin\AdminBar() )->add_hook();

    if ( is_admin() ) {
        if ( is_multisite() ) {
            ( new NginxCacheController\Admin\NetworkAdminPage() )->add_hook();
        }
        ( new NginxCacheController\Admin\AdminPage() )->add_hook();
    }
}, 1 );

// Multisite: create table for new sites
if ( is_multisite() ) {
    add_action( 'wpmu_new_blog', function ( $blog_id ) {
        NginxCacheController\Multisite\NetworkManager::createTableForSite( $blog_id );
    } );
}

// WP-CLI command
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    WP_CLI::add_command( 'nginx', NginxCacheController\Cli\NginxCommand::class );
}
