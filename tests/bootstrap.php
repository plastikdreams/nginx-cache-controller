<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

// WordPress定数のスタブ
if (!defined('ABSPATH')) {
    define('ABSPATH', '/tmp/wordpress/');
}
if (!defined('WPINC')) {
    define('WPINC', 'wp-includes');
}

// WP_CLI stub classes
if (!class_exists('WP_CLI_Command')) {
    class WP_CLI_Command {}
}
if (!class_exists('WP_CLI')) {
    class WP_CLI
    {
        public static function success(string $msg): void {}
        public static function error(string $msg): void {}
        public static function add_command(string $name, string $class): void {}
    }
}
if (!class_exists('WP_Admin_Bar')) {
    class WP_Admin_Bar
    {
        public function add_menu(array $args): void {}
    }
}
if (!class_exists('WP_Role')) {
    class WP_Role
    {
        public function add_cap(string $cap): void {}
    }
}
if (!class_exists('WP_Post')) {
    class WP_Post
    {
        public int    $ID          = 0;
        public string $post_status = 'publish';
        public string $post_type   = 'post';
    }
}
if (!class_exists('WP_Comment')) {
    class WP_Comment
    {
        public int $comment_ID      = 0;
        public int $comment_post_ID = 0;
    }
}
