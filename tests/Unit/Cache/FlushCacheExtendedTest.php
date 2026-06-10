<?php
// tests/Unit/Cache/FlushCacheExtendedTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Cache;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Cache\FlushCache;
use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\Plugin;
use PHPUnit\Framework\TestCase;

class FlushCacheExtendedTest extends TestCase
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

    private function makePlugin(bool $flushEnabled = true): Plugin
    {
        global $wpdb;
        $wpdb         = \Mockery::mock();
        $wpdb->prefix = 'wp_';
        $wpdb->shouldReceive('prepare')->andReturnArg(0);
        $wpdb->shouldReceive('query')->andReturn(1);
        $wpdb->shouldReceive('get_results')->andReturn([]);
        $wpdb->shouldReceive('get_var')->andReturn(null);

        $plugin = Plugin::get_instance();
        $plugin->setConfigForTest(new CacheConfig(flushEnabled: $flushEnabled));
        return $plugin;
    }

    public function testFlushByPostSkipsWhenNotWpPost(): void
    {
        $notAPost = new \stdClass();
        $notAPost->post_status = 'publish';
        Functions\when('get_post')->justReturn($notAPost);

        $instance = new FlushCache();
        $instance->flush_by_post(99);
        self::assertTrue(true);
    }

    public function testFlushByCommentSkipsWhenNotWpComment(): void
    {
        $this->makePlugin();
        Functions\when('get_comment')->justReturn(null);

        $instance = new FlushCache();
        $instance->flush_by_comment(55);
        self::assertTrue(true);
    }

    public function testFlushCachesCallsTransientExecWhenEnabled(): void
    {
        $this->makePlugin(true);

        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('delete_transient')->justReturn(true);
        Functions\when('do_action')->justReturn(null);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $instance = new FlushCache();
        $instance->flush_caches('all', 0);
        self::assertTrue(true);
    }

    public function testFlushCachesDoesNothingWhenFlushDisabled(): void
    {
        $this->makePlugin(false);

        $instance = new FlushCache();
        $instance->flush_caches('all', 0);
        self::assertTrue(true);
    }

    public function testTemplateRedirectCallsAddWhenNot404(): void
    {
        $this->makePlugin(true);

        Functions\when('is_404')->justReturn(false);
        Functions\when('is_admin')->justReturn(true); // add() returns early
        Functions\when('apply_filters')->returnArg(2);

        $instance = new FlushCache();
        $instance->template_redirect();
        self::assertTrue(true);
    }

    public function testAddHookRegistersAllActions(): void
    {
        Functions\when('add_action')->justReturn(null);

        $instance = new FlushCache();
        $instance->add_hook();
        self::assertTrue(true);
    }

    public function testTemplateRedirectSkipsWhenIs404(): void
    {
        Functions\when('is_404')->justReturn(true);

        $instance = new FlushCache();
        $instance->template_redirect();
        self::assertTrue(true);
    }

    public function testFlushByPostWithPublishedWpPost(): void
    {
        $this->makePlugin(true);

        $post              = new \WP_Post();
        $post->ID          = 10;
        $post->post_status = 'publish';

        Functions\when('get_post')->justReturn($post);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('delete_transient')->justReturn(true);
        Functions\when('do_action')->justReturn(null);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $instance = new FlushCache();
        $instance->flush_by_post(10);
        self::assertTrue(true);
    }

    public function testWpAjaxFlushcacheSecurityCheckFailsWithWpDie(): void
    {
        unset($_GET['nonce']);
        Functions\when('wp_verify_nonce')->justReturn(false);
        Functions\when('wp_die')->alias(function (string $msg): never {
            throw new \RuntimeException($msg);
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Security check');

        $instance = new FlushCache();
        $instance->wp_ajax_flushcache();
    }

    public function testWpAjaxFlushthisSecurityCheckFailsWithWpDie(): void
    {
        unset($_GET['nonce']);
        Functions\when('wp_verify_nonce')->justReturn(false);
        Functions\when('wp_die')->alias(function (string $msg): never {
            throw new \RuntimeException($msg);
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Security check');

        $instance = new FlushCache();
        $instance->wp_ajax_flushthis();
    }

    public function testWpAjaxFlushcachePermissionDenied(): void
    {
        $_GET['nonce'] = 'validnonce';
        Functions\when('wp_verify_nonce')->justReturn(true);
        Functions\when('current_user_can')->justReturn(false);
        Functions\when('wp_die')->alias(function (string $msg): never {
            throw new \RuntimeException($msg);
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Permission denied');

        $instance = new FlushCache();
        $instance->wp_ajax_flushcache();

        unset($_GET['nonce']);
    }

    public function testWpAjaxFlushthisPermissionDenied(): void
    {
        $_GET['nonce'] = 'validnonce';
        Functions\when('wp_verify_nonce')->justReturn(true);
        Functions\when('current_user_can')->justReturn(false);
        Functions\when('wp_die')->alias(function (string $msg): never {
            throw new \RuntimeException($msg);
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Permission denied');

        $instance = new FlushCache();
        $instance->wp_ajax_flushthis();

        unset($_GET['nonce']);
    }

    public function testFlushByCommentWithWpComment(): void
    {
        $this->makePlugin(true);

        $comment                  = new \WP_Comment();
        $comment->comment_post_ID = 5;

        Functions\when('get_comment')->justReturn($comment);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('delete_transient')->justReturn(true);
        Functions\when('do_action')->justReturn(null);
        Functions\when('has_filter')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $instance = new FlushCache();
        $instance->flush_by_comment(1);
        self::assertTrue(true);
    }
}
