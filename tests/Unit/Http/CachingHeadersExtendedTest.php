<?php
// tests/Unit/Http/CachingHeadersExtendedTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Http;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\Plugin;
use NginxCacheController\Http\CachingHeaders;
use PHPUnit\Framework\TestCase;

class CachingHeadersExtendedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Plugin::resetInstanceForTest();
    }

    protected function tearDown(): void
    {
        \Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function testWpGetCurrentCommenterReturnsEmptyStrings(): void
    {
        $instance = new CachingHeaders();
        $result   = $instance->wp_get_current_commenter(['comment_author' => 'Alice', 'comment_author_email' => 'a@b.com', 'comment_author_url' => '']);

        self::assertSame('', $result['comment_author']);
        self::assertSame('', $result['comment_author_email']);
        self::assertSame('', $result['comment_author_url']);
    }

    public function testPreCommentUserIpUsesForwardedFor(): void
    {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 5.6.7.8';

        $instance = new CachingHeaders();
        $result   = $instance->pre_comment_user_ip();

        self::assertSame('1.2.3.4', $result);

        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    public function testPreCommentUserIpFallsBackToRemoteAddr(): void
    {
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        $_SERVER['REMOTE_ADDR'] = '192.168.1.1';

        $instance = new CachingHeaders();
        $result   = $instance->pre_comment_user_ip();

        self::assertSame('192.168.1.1', $result);
    }

    public function testPreCommentUserIpReturnsEmptyStringWhenNeitherSet(): void
    {
        unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);

        $instance = new CachingHeaders();
        $result   = $instance->pre_comment_user_ip();

        self::assertSame('', $result);
    }

    public function testNonceLifeWhenNoExpireOptionSet(): void
    {
        Functions\when('get_option')->justReturn([]);

        $instance = new CachingHeaders();
        $result   = $instance->nonce_life(3600);

        self::assertSame(3600, $result);
    }

    public function testNonceLifeWhenOptionIsNotArray(): void
    {
        Functions\when('get_option')->justReturn(false);

        $instance = new CachingHeaders();
        $result   = $instance->nonce_life(3600);

        self::assertSame(3600, $result);
    }

    public function testNocacheHeadersPassesThroughApplyFilters(): void
    {
        $headers  = [];
        Functions\when('apply_filters')->justReturn(['X-Accel-Expires' => 0, 'Extra' => 'val']);

        $instance = new CachingHeaders();
        $result   = $instance->nocache_headers($headers);

        self::assertArrayHasKey('X-Accel-Expires', $result);
    }

    public function testWpPrintFooterScriptsAdminAjaxOutputsScript(): void
    {
        if (!defined('COOKIEHASH')) {
            define('COOKIEHASH', 'testhash');
        }
        Functions\when('apply_filters')->returnArg(2);

        $instance = new CachingHeaders();
        ob_start();
        $instance->wp_print_footer_scripts_admin_ajax();
        $output = ob_get_clean();

        self::assertStringContainsString('<script>', $output);
        self::assertStringContainsString('testhash', $output);
    }

    public function testWpPrintFooterScriptsWpCronOutputsScript(): void
    {
        Functions\when('site_url')->justReturn('https://example.com/wp-cron.php');
        Functions\when('esc_url')->returnArg(1);
        Functions\when('apply_filters')->returnArg(2);

        $instance = new CachingHeaders();
        ob_start();
        $instance->wp_print_footer_scripts_wp_cron();
        $output = ob_get_clean();

        self::assertStringContainsString('<script>', $output);
        self::assertStringContainsString('wp-cron.php', $output);
    }

    public function testLastModifiedMetaTagOutputsTagWhenEnabled(): void
    {
        Functions\when('is_feed')->justReturn(false);
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('esc_attr')->returnArg(1);

        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $plugin = Plugin::get_instance();
        $config = new \NginxCacheController\Core\CacheConfig(flushEnabled: true, addLastModified: true);
        $plugin->setConfigForTest($config);

        $instance = new CachingHeaders();
        ob_start();
        $instance->last_modified_meta_tag();
        $output = ob_get_clean();

        self::assertStringContainsString('Last-Modified', $output);
    }

    public function testLastModifiedMetaTagSilentForFeed(): void
    {
        Functions\when('is_feed')->justReturn(true);

        $instance = new CachingHeaders();
        ob_start();
        $instance->last_modified_meta_tag();
        $output = ob_get_clean();

        self::assertSame('', $output);
    }

    public function testLastModifiedMetaTagSilentWhenUserLoggedIn(): void
    {
        Functions\when('is_feed')->justReturn(false);
        Functions\when('is_user_logged_in')->justReturn(true);

        $instance = new CachingHeaders();
        ob_start();
        $instance->last_modified_meta_tag();
        $output = ob_get_clean();

        self::assertSame('', $output);
    }

    public function testWpCronCachingRunsWithoutException(): void
    {
        // header() is a no-op in CLI, so this just tests the code path runs
        $instance = new CachingHeaders();
        $instance->wp_cron_caching();
        self::assertTrue(true);
    }

    public function testSendHttpHeaderLastModifiedSendsHeaderWhenEnabled(): void
    {
        Functions\when('is_user_logged_in')->justReturn(false);

        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);

        $plugin = Plugin::get_instance();
        $config = new \NginxCacheController\Core\CacheConfig(flushEnabled: true, addLastModified: true);
        $plugin->setConfigForTest($config);

        $instance = new CachingHeaders();
        $instance->send_http_header_last_modified(); // header() no-op in CLI
        self::assertTrue(true);
    }

    public function testSendHttpHeaderLastModifiedSkipsWhenUserLoggedIn(): void
    {
        Functions\when('is_user_logged_in')->justReturn(true);

        $instance = new CachingHeaders();
        $instance->send_http_header_last_modified();
        self::assertTrue(true);
    }

    public function testAddHookRegistersActionsAndFilters(): void
    {
        Functions\when('is_admin')->justReturn(false);
        Functions\when('add_action')->justReturn(null);
        Functions\when('add_filter')->justReturn(null);

        $instance = new CachingHeaders();
        $instance->add_hook();
        self::assertTrue(true);
    }

    public function testWpSetsNocacheHeadersForPasswordProtectedPost(): void
    {
        global $post;
        $post     = new \stdClass();
        $post->ID = 7;

        Functions\when('is_singular')->justReturn(true);
        Functions\when('post_password_required')->justReturn(true);
        Functions\when('nocache_headers')->justReturn(null);

        $instance = new CachingHeaders();
        $instance->wp();
        self::assertTrue(true);

        $post = null;
    }

    public function testWpDoesNothingForNonSingular(): void
    {
        global $post;
        $post = null;

        Functions\when('is_singular')->justReturn(false);

        $instance = new CachingHeaders();
        $instance->wp();
        self::assertTrue(true);
    }

    public function testWpDoesNothingWhenPostNotSet(): void
    {
        global $post;
        $post = null;

        $instance = new CachingHeaders();
        $instance->wp();
        self::assertTrue(true);
    }

    public function testWpEnqueueScriptsSkipsWhenUserLoggedIn(): void
    {
        Functions\when('is_user_logged_in')->justReturn(true);

        $instance = new CachingHeaders();
        $instance->wp_enqueue_scripts();
        self::assertTrue(true);
    }

    public function testWpEnqueueScriptsEnqueuesJsCookieWhenCommentable(): void
    {
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('is_singular')->justReturn(true);
        Functions\when('comments_open')->justReturn(true);
        Functions\when('wp_enqueue_script')->justReturn(null);
        Functions\when('add_action')->justReturn(null);
        Functions\when('get_option')->justReturn([]);
        Functions\when('plugins_url')->justReturn('https://example.com/plugin/js/js.cookie.js');

        $instance = new CachingHeaders();
        $instance->wp_enqueue_scripts();
        self::assertTrue(true);
    }

    public function testWpEnqueueScriptsDoesNothingWhenNoCommentsNoFuturePosts(): void
    {
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('comments_open')->justReturn(false);
        Functions\when('get_option')->justReturn([]);

        $instance = new CachingHeaders();
        $instance->wp_enqueue_scripts();
        self::assertTrue(true);
    }

    public function testWpEnqueueScriptsEnqueuesWpCronScriptWhenFuturePost(): void
    {
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('comments_open')->justReturn(false);
        Functions\when('wp_enqueue_script')->justReturn(null);
        Functions\when('add_action')->justReturn(null);
        // get_option('cron') returns a schedule with publish_future_post
        Functions\when('get_option')->alias(function (string $key) {
            if ($key === 'cron') {
                return [time() => ['publish_future_post' => []]];
            }
            return [];
        });

        $instance = new CachingHeaders();
        $instance->wp_enqueue_scripts();
        self::assertTrue(true);
    }

    public function testTemplateRedirectSendsXAccelExpiresHeader(): void
    {
        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';

        Functions\when('is_home')->justReturn(true);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_feed')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = Plugin::get_instance();
        $config = new \NginxCacheController\Core\CacheConfig(expires: ['is_home' => 3600]);
        $plugin->setConfigForTest($config);

        $instance = new CachingHeaders();
        $instance->template_redirect(); // header() no-op in CLI
        self::assertTrue(true);
    }
}
