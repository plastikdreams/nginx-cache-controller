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
