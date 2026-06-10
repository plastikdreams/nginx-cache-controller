<?php
// tests/Unit/Core/PageTypeTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\PageType;
use PHPUnit\Framework\TestCase;

class PageTypeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function testFromWpReturnsHome(): void
    {
        Functions\when('is_home')->justReturn(true);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_feed')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        self::assertSame(PageType::Home, PageType::fromWP());
    }

    public function testFromWpReturnsFeed(): void
    {
        Functions\when('is_home')->justReturn(false);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_feed')->justReturn(true);
        Functions\when('apply_filters')->returnArg(2);

        self::assertSame(PageType::Feed, PageType::fromWP());
    }

    public function testFromWpReturnsOtherWhenNoConditionMatches(): void
    {
        Functions\when('is_home')->justReturn(false);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_feed')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        self::assertSame(PageType::Other, PageType::fromWP());
    }

    public function testDbValueReturnsExpectedString(): void
    {
        self::assertSame('is_home',     PageType::Home->dbValue());
        self::assertSame('is_archive',  PageType::Archive->dbValue());
        self::assertSame('is_singular', PageType::Singular->dbValue());
        self::assertSame('is_feed',     PageType::Feed->dbValue());
        self::assertSame('other',       PageType::Other->dbValue());
    }
}
