# PHP 8.5 対応 & マルチサイット対応 実装計画

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Nginx Cache Controller を PHP 8.5 完全対応・WordPress マルチサイット対応（ネットワーク管理 + 全サイット横断フラッシュ）に刷新する

**Architecture:** PSR-4 名前空間 `NginxCacheController\` で `src/` に全クラスを配置し、`spl_autoload_register` でオートロード。`NginxChampuru` クラスを `class_alias` で後方互換維持。マルチサイットは WordPress 標準の `$wpdb->prefix` ベースのサイット別テーブルで対応。

**Tech Stack:** PHP 8.1+（8.5 で検証済み）、PHPUnit 10、Brain\Monkey 2.x（WP 関数モック）、WordPress 5.0+

---

## ファイルマップ

| 操作 | パス | 役割 |
|------|------|------|
| 作成 | `composer.json` | dev deps（PHPUnit, Brain\Monkey）+ autoload |
| 作成 | `phpunit.xml` | PHPUnit 設定 |
| 作成 | `tests/bootstrap.php` | テスト用ブートストラップ |
| 作成 | `src/Core/FlushMode.php` | enum（none/single/almost/all） |
| 作成 | `src/Core/PageType.php` | enum（home/archive/singular/feed/other） |
| 作成 | `src/Core/CacheConfig.php` | readonly value object |
| 作成 | `src/Core/CacheKey.php` | キャッシュキー生成（MD5 + filter） |
| 作成 | `src/Core/CacheFileResolver.php` | ファイルパス解決（cache_levels 対応） |
| 作成 | `src/Migration/Migrator.php` | DBスキーマ・バージョン管理 |
| 作成 | `src/Cache/CacheStore.php` | DBテーブル CRUD |
| 作成 | `src/Multisite/SiteConfig.php` | ネットワーク + サイット設定マージ |
| 作成 | `src/Core/Plugin.php` | メインクラス（NginxChampuru 置き換え） |
| 作成 | `src/Http/CachingHeaders.php` | X-Accel-Expires ヘッダー送信 |
| 作成 | `src/Cache/FlushCache.php` | フラッシュトリガー + AJAX |
| 作成 | `src/Multisite/NetworkManager.php` | 全サイット横断フラッシュ |
| 作成 | `src/Admin/AdminPage.php` | サイット管理画面 |
| 作成 | `src/Admin/NetworkAdminPage.php` | ネットワーク管理画面（新規） |
| 作成 | `src/Admin/AdminBar.php` | 管理バーボタン |
| 作成 | `src/Admin/views/admin-panel.php` | 管理画面テンプレート |
| 作成 | `src/Admin/views/network-admin-panel.php` | ネットワーク管理テンプレート |
| 作成 | `src/Cli/NginxCommand.php` | WP-CLI（`wp nginx` コマンド） |
| 変更 | `nginx-champuru.php` | autoloader + class_alias + 新クラス呼び出し |
| 変更 | `uninstall.php` | マルチサイット全テーブル削除 |
| 削除 | `includes/*.php` | 旧クラスファイル（全て src/ に移行後） |

---

## Task 1: プロジェクトスキャフォルディング

**Files:**
- Create: `composer.json`
- Create: `phpunit.xml`
- Create: `tests/bootstrap.php`

- [ ] **Step 1: composer.json を作成する**

```json
{
    "name": "megumiteam/nginx-cache-controller",
    "description": "WordPress plugin for Nginx reverse proxy cache control",
    "type": "wordpress-plugin",
    "require": {
        "php": ">=8.1"
    },
    "require-dev": {
        "phpunit/phpunit": "^10.0",
        "brain/monkey": "^2.6"
    },
    "autoload": {
        "psr-4": {
            "NginxCacheController\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "NginxCacheController\\Tests\\": "tests/"
        }
    }
}
```

- [ ] **Step 2: phpunit.xml を作成する**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="tests/bootstrap.php"
         colors="true">
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>src</directory>
        </include>
    </source>
</phpunit>
```

- [ ] **Step 3: tests/bootstrap.php を作成する**

```php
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
```

- [ ] **Step 4: 依存インストールとディレクトリ作成**

```bash
composer install
mkdir -p tests/Unit/Core tests/Unit/Cache tests/Unit/Multisite tests/Unit/Migration
mkdir -p src/Core src/Http src/Cache src/Multisite src/Admin/views src/Cli src/Migration
```

- [ ] **Step 5: コミット**

```bash
git add composer.json phpunit.xml tests/bootstrap.php
git commit -m "chore: add composer, phpunit config and test bootstrap"
```

---

## Task 2: FlushMode と PageType enum

**Files:**
- Create: `src/Core/FlushMode.php`
- Create: `src/Core/PageType.php`
- Create: `tests/Unit/Core/FlushModeTest.php`
- Create: `tests/Unit/Core/PageTypeTest.php`

- [ ] **Step 1: FlushModeTest を書く**

```php
<?php
// tests/Unit/Core/FlushModeTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use NginxCacheController\Core\FlushMode;
use PHPUnit\Framework\TestCase;

class FlushModeTest extends TestCase
{
    public function testFromValidOption(): void
    {
        self::assertSame(FlushMode::None,   FlushMode::fromOption('none'));
        self::assertSame(FlushMode::Single, FlushMode::fromOption('single'));
        self::assertSame(FlushMode::Almost, FlushMode::fromOption('almost'));
        self::assertSame(FlushMode::All,    FlushMode::fromOption('all'));
    }

    public function testFromInvalidOptionReturnsNone(): void
    {
        self::assertSame(FlushMode::None, FlushMode::fromOption('invalid'));
        self::assertSame(FlushMode::None, FlushMode::fromOption(''));
    }

    public function testValueReturnsBackingString(): void
    {
        self::assertSame('almost', FlushMode::Almost->value);
    }
}
```

- [ ] **Step 2: テストが失敗することを確認**

```bash
./vendor/bin/phpunit tests/Unit/Core/FlushModeTest.php
```
期待: `FlushMode not found` エラー

- [ ] **Step 3: FlushMode を実装する**

```php
<?php
// src/Core/FlushMode.php
declare(strict_types=1);

namespace NginxCacheController\Core;

enum FlushMode: string
{
    case None   = 'none';
    case Single = 'single';
    case Almost = 'almost';
    case All    = 'all';

    public static function fromOption(string $value): self
    {
        return self::tryFrom($value) ?? self::None;
    }
}
```

- [ ] **Step 4: PageTypeTest を書く**

```php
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
```

- [ ] **Step 5: PageType を実装する**

```php
<?php
// src/Core/PageType.php
declare(strict_types=1);

namespace NginxCacheController\Core;

enum PageType: string
{
    case Home     = 'is_home';
    case Archive  = 'is_archive';
    case Singular = 'is_singular';
    case Feed     = 'is_feed';
    case Other    = 'other';

    /** WordPress テンプレート条件タグからページ種別を返す */
    public static function fromWP(): self
    {
        $type = match (true) {
            is_home()     => self::Home,
            is_archive()  => self::Archive,
            is_singular() => self::Singular,
            is_feed()     => self::Feed,
            default       => self::Other,
        };

        // 後方互換フィルター: 'nginxchampuru_get_post_type' は文字列を受け取る
        $filtered = apply_filters('nginxchampuru_get_post_type', $type->value);
        return self::tryFrom($filtered) ?? $type;
    }

    /** DBカラム用の文字列値（後方互換） */
    public function dbValue(): string
    {
        return $this->value;
    }
}
```

- [ ] **Step 6: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Core/FlushModeTest.php tests/Unit/Core/PageTypeTest.php
```
期待: 全テスト PASS

- [ ] **Step 7: コミット**

```bash
git add src/Core/FlushMode.php src/Core/PageType.php tests/Unit/Core/
git commit -m "feat: add FlushMode and PageType enums"
```

---

## Task 3: CacheConfig readonly value object

**Files:**
- Create: `src/Core/CacheConfig.php`
- Create: `tests/Unit/Core/CacheConfigTest.php`

- [ ] **Step 1: テストを書く**

```php
<?php
// tests/Unit/Core/CacheConfigTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;
use PHPUnit\Framework\TestCase;

class CacheConfigTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $config = new CacheConfig();

        self::assertSame('/var/cache/nginx', $config->cacheDir);
        self::assertSame('1:2', $config->cacheLevels);
        self::assertSame(FlushMode::Almost, $config->publishMode);
        self::assertSame(FlushMode::Single, $config->commentMode);
        self::assertFalse($config->flushEnabled);
        self::assertFalse($config->addLastModified);
        self::assertSame([], $config->expires);
    }

    public function testWithExpiresReturnsNewInstance(): void
    {
        $original = new CacheConfig();
        $updated  = $original->withExpires(['is_home' => 3600]);

        self::assertNotSame($original, $updated);
        self::assertSame([], $original->expires);
        self::assertSame(['is_home' => 3600], $updated->expires);
        self::assertSame($original->cacheDir, $updated->cacheDir);
    }

    public function testMaxExpire(): void
    {
        $config = new CacheConfig(expires: ['is_home' => 3600, 'is_singular' => 86400]);
        self::assertSame(86400, $config->maxExpire());
    }

    public function testMaxExpireWithNoExpiresReturnsDefault(): void
    {
        $config = new CacheConfig();
        self::assertSame(86400, $config->maxExpire());
    }
}
```

- [ ] **Step 2: テストが失敗することを確認**

```bash
./vendor/bin/phpunit tests/Unit/Core/CacheConfigTest.php
```
期待: `CacheConfig not found` エラー

- [ ] **Step 3: CacheConfig を実装する**

```php
<?php
// src/Core/CacheConfig.php
declare(strict_types=1);

namespace NginxCacheController\Core;

final class CacheConfig
{
    public function __construct(
        public readonly string    $cacheDir        = '/var/cache/nginx',
        public readonly string    $cacheLevels      = '1:2',
        public readonly FlushMode $publishMode      = FlushMode::Almost,
        public readonly FlushMode $commentMode      = FlushMode::Single,
        public readonly bool      $flushEnabled     = false,
        public readonly bool      $addLastModified  = false,
        public readonly array     $expires          = [],
    ) {}

    public function withExpires(array $expires): self
    {
        return new self(
            cacheDir:       $this->cacheDir,
            cacheLevels:    $this->cacheLevels,
            publishMode:    $this->publishMode,
            commentMode:    $this->commentMode,
            flushEnabled:   $this->flushEnabled,
            addLastModified: $this->addLastModified,
            expires:        $expires,
        );
    }

    public function maxExpire(): int
    {
        if (!empty($this->expires)) {
            return (int) max($this->expires);
        }
        return 86400;
    }

    public function expireFor(string $pageTypeDbValue): int
    {
        return isset($this->expires[$pageTypeDbValue])
            ? (int) $this->expires[$pageTypeDbValue]
            : $this->maxExpire();
    }
}
```

- [ ] **Step 4: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Core/CacheConfigTest.php
```
期待: 全テスト PASS

- [ ] **Step 5: コミット**

```bash
git add src/Core/CacheConfig.php tests/Unit/Core/CacheConfigTest.php
git commit -m "feat: add CacheConfig readonly value object"
```

---

## Task 4: CacheKey と CacheFileResolver

**Files:**
- Create: `src/Core/CacheKey.php`
- Create: `src/Core/CacheFileResolver.php`
- Create: `tests/Unit/Core/CacheKeyTest.php`
- Create: `tests/Unit/Core/CacheFileResolverTest.php`

- [ ] **Step 1: CacheKeyTest を書く**

```php
<?php
// tests/Unit/Core/CacheKeyTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\CacheKey;
use PHPUnit\Framework\TestCase;

class CacheKeyTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testGenerateReturnsMd5OfUrl(): void
    {
        Functions\when('has_filter')->justReturn(false);

        $url = 'https://example.com/';
        self::assertSame(md5($url), CacheKey::generate($url));
    }

    public function testGenerateAppliesFilter(): void
    {
        Functions\when('has_filter')
            ->with('nginxchampuru_get_reverse_proxy_key')
            ->justReturn(true);
        Functions\when('apply_filters')
            ->with('nginxchampuru_get_reverse_proxy_key', 'https://example.com/')
            ->justReturn('custom-key');

        self::assertSame('custom-key', CacheKey::generate('https://example.com/'));
    }
}
```

- [ ] **Step 2: CacheFileResolverTest を書く**

```php
<?php
// tests/Unit/Core/CacheFileResolverTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use NginxCacheController\Core\CacheFileResolver;
use PHPUnit\Framework\TestCase;

class CacheFileResolverTest extends TestCase
{
    public function testResolveWithLevels1Colon2(): void
    {
        // key = "d41d8cd98f00b204e9800998ecf8427e"
        // levels "1:2": offset=1 → substr(key, -1, 1) = "e"
        //                offset=3 → substr(key, -3, 2) = "27"
        // expected: /var/cache/nginx/e/27/d41d8cd98f00b204e9800998ecf8427e
        $key      = 'd41d8cd98f00b204e9800998ecf8427e';
        $expected = '/var/cache/nginx/e/27/' . $key;

        self::assertSame($expected, CacheFileResolver::resolve($key, '/var/cache/nginx', '1:2'));
    }

    public function testResolveWithSingleLevel(): void
    {
        $key      = 'abcdef1234567890abcdef1234567890';
        // levels "2": offset=2 → substr(key, -2, 2) = "90"
        $expected = '/cache/90/' . $key;

        self::assertSame($expected, CacheFileResolver::resolve($key, '/cache', '2'));
    }

    public function testResolveMultipleKeys(): void
    {
        $keys   = ['aaaa', 'bbbb'];
        $result = CacheFileResolver::resolveMany($keys, '/cache', '1');

        self::assertCount(2, $result);
        self::assertStringContainsString('/cache/a/aaaa', $result[0]);
        self::assertStringContainsString('/cache/b/bbbb', $result[1]);
    }
}
```

- [ ] **Step 3: テストが失敗することを確認**

```bash
./vendor/bin/phpunit tests/Unit/Core/CacheKeyTest.php tests/Unit/Core/CacheFileResolverTest.php
```

- [ ] **Step 4: CacheKey を実装する**

```php
<?php
// src/Core/CacheKey.php
declare(strict_types=1);

namespace NginxCacheController\Core;

final class CacheKey
{
    public static function generate(string $url): string
    {
        if (has_filter('nginxchampuru_get_reverse_proxy_key')) {
            return (string) apply_filters('nginxchampuru_get_reverse_proxy_key', $url);
        }
        return md5($url);
    }
}
```

- [ ] **Step 5: CacheFileResolver を実装する**

```php
<?php
// src/Core/CacheFileResolver.php
declare(strict_types=1);

namespace NginxCacheController\Core;

final class CacheFileResolver
{
    /**
     * Nginx cache_levels アルゴリズム（末尾から文字を取る）でファイルパスを解決する。
     * 既存の get_cache_file() の動作を完全に踏襲する。
     */
    public static function resolve(string $key, string $cacheDir, string $cacheLevels): string
    {
        $levels = explode(':', $cacheLevels);
        $parts  = [$cacheDir];
        $offset = 0;

        foreach ($levels as $level) {
            $offset += (int) $level;
            $parts[] = substr($key, -$offset, (int) $level);
        }

        $parts[] = $key;
        return implode('/', $parts);
    }

    /** @return string[] */
    public static function resolveMany(array $keys, string $cacheDir, string $cacheLevels): array
    {
        return array_map(
            static fn(string $k) => self::resolve($k, $cacheDir, $cacheLevels),
            $keys
        );
    }
}
```

- [ ] **Step 6: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Core/CacheKeyTest.php tests/Unit/Core/CacheFileResolverTest.php
```
期待: 全テスト PASS

- [ ] **Step 7: コミット**

```bash
git add src/Core/CacheKey.php src/Core/CacheFileResolver.php tests/Unit/Core/
git commit -m "feat: add CacheKey and CacheFileResolver"
```

---

## Task 5: Migrator

**Files:**
- Create: `src/Migration/Migrator.php`
- Create: `tests/Unit/Migration/MigratorTest.php`

- [ ] **Step 1: テストを書く**

```php
<?php
// tests/Unit/Migration/MigratorTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Migration;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Migration\Migrator;
use PHPUnit\Framework\TestCase;

class MigratorTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testGetPendingMigrationsWhenFreshInstall(): void
    {
        $migrator = new Migrator($this->makeMockWpdb(), '3.3.4', '0', 'wp_nginxchampuru');
        $pending  = $migrator->getPendingMigrations();

        self::assertContains('1.1.5', $pending);
        self::assertContains('1.2.1', $pending);
        self::assertContains('1.4.2', $pending);
    }

    public function testGetPendingMigrationsWhenAlreadyUpToDate(): void
    {
        $migrator = new Migrator($this->makeMockWpdb(), '3.3.4', '3.3.4', 'wp_nginxchampuru');
        $pending  = $migrator->getPendingMigrations();

        self::assertEmpty($pending);
    }

    public function testGetPendingMigrationsPartialUpgrade(): void
    {
        $migrator = new Migrator($this->makeMockWpdb(), '3.3.4', '1.1.5', 'wp_nginxchampuru');
        $pending  = $migrator->getPendingMigrations();

        self::assertNotContains('1.1.5', $pending);
        self::assertContains('1.2.1', $pending);
        self::assertContains('1.4.2', $pending);
    }

    public function testCreateTableSqlContainsExpectedColumns(): void
    {
        $migrator = new Migrator($this->makeMockWpdb(), '3.3.4', '0', 'wp_nginxchampuru');
        $sql      = $migrator->getCreateTableSql();

        self::assertStringContainsString('cache_key', $sql);
        self::assertStringContainsString('cache_id', $sql);
        self::assertStringContainsString('cache_type', $sql);
        self::assertStringContainsString('cache_url', $sql);
        self::assertStringContainsString('cache_saved', $sql);
    }

    private function makeMockWpdb(): \stdClass
    {
        // wpdb の最低限スタブ（実際のDBは不要）
        $wpdb = new \stdClass();
        $wpdb->get_var   = fn() => null;
        $wpdb->query     = fn() => true;
        $wpdb->last_error = '';
        return $wpdb;
    }
}
```

- [ ] **Step 2: テストが失敗することを確認**

```bash
./vendor/bin/phpunit tests/Unit/Migration/MigratorTest.php
```

- [ ] **Step 3: Migrator を実装する**

```php
<?php
// src/Migration/Migrator.php
declare(strict_types=1);

namespace NginxCacheController\Migration;

final class Migrator
{
    /** マイグレーションバージョン（昇順で定義） */
    private const VERSIONS = ['1.1.5', '1.2.1', '1.4.2'];

    public function __construct(
        private readonly \wpdb  $wpdb,
        private readonly string $pluginVersion,
        private string          $dbVersion,
        private readonly string $table,
    ) {}

    /** @return string[] 未適用のマイグレーションバージョン一覧 */
    public function getPendingMigrations(): array
    {
        return array_values(array_filter(
            self::VERSIONS,
            fn(string $v) => version_compare($this->dbVersion, $v, '<'),
        ));
    }

    public function getCreateTableSql(): string
    {
        return "CREATE TABLE `{$this->table}` (
            `cache_key`   varchar(32)         NOT NULL,
            `cache_id`    bigint unsigned      NOT NULL DEFAULT 0,
            `cache_type`  varchar(11)          NOT NULL,
            `cache_url`   varchar(256)         DEFAULT NULL,
            `cache_saved` timestamp            NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`cache_key`),
            KEY `cache_id`    (`cache_id`),
            KEY `cache_saved` (`cache_saved`),
            KEY `cache_url`   (`cache_url`),
            KEY `cache_type`  (`cache_type`)
        );";
    }

    public function run(): void
    {
        if ($this->tableExists()) {
            foreach ($this->getPendingMigrations() as $version) {
                $this->runMigration($version);
            }
        } else {
            $this->createTable();
        }
        update_option('nginxchampuru-db_version', $this->pluginVersion);
        $this->dbVersion = $this->pluginVersion;
    }

    public function createTable(): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($this->getCreateTableSql());
    }

    private function tableExists(): bool
    {
        return $this->wpdb->get_var("SHOW TABLES LIKE '{$this->table}'") === $this->table;
    }

    private function runMigration(string $version): void
    {
        match ($version) {
            '1.1.5' => $this->migrate115(),
            '1.2.1' => $this->migrate121(),
            '1.4.2' => $this->migrate142(),
        };
    }

    private function migrate115(): void
    {
        $this->wpdb->query("ALTER TABLE `{$this->table}` ADD COLUMN `cache_url` varchar(256)");
    }

    private function migrate121(): void
    {
        $this->wpdb->query(
            "ALTER TABLE `{$this->table}` ADD COLUMN `cache_saved` timestamp DEFAULT CURRENT_TIMESTAMP NOT NULL"
        );
        $this->wpdb->query("ALTER TABLE `{$this->table}` ADD INDEX `cache_saved`(`cache_saved`)");
        $this->wpdb->query("ALTER TABLE `{$this->table}` ADD INDEX `cache_url`(`cache_url`)");
        $this->wpdb->query("UPDATE `{$this->table}` SET `cache_saved` = CURRENT_TIMESTAMP");
    }

    private function migrate142(): void
    {
        $this->addCaps();
    }

    public function addCaps(): void
    {
        if (!function_exists('get_role')) {
            return;
        }

        $adminRole = get_role('administrator');
        if ($adminRole instanceof \WP_Role) {
            $adminRole->add_cap('flush_cache_single');
            $adminRole->add_cap('flush_cache_all');
        }

        $editorRole = get_role('editor');
        if ($editorRole instanceof \WP_Role) {
            $editorRole->add_cap('flush_cache_single');
            $editorRole->add_cap('flush_cache_all');
        }

        $authorRole = get_role('author');
        if ($authorRole instanceof \WP_Role) {
            $authorRole->add_cap('flush_cache_single');
        }
    }
}
```

- [ ] **Step 4: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Migration/MigratorTest.php
```
期待: 全テスト PASS

- [ ] **Step 5: コミット**

```bash
git add src/Migration/Migrator.php tests/Unit/Migration/
git commit -m "feat: add Migrator with match-based version migrations"
```

---

## Task 6: CacheStore

**Files:**
- Create: `src/Cache/CacheStore.php`
- Create: `tests/Unit/Cache/CacheStoreTest.php`

- [ ] **Step 1: テストを書く**

```php
<?php
// tests/Unit/Cache/CacheStoreTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Cache;

use Brain\Monkey;
use NginxCacheController\Cache\CacheStore;
use NginxCacheController\Core\PageType;
use PHPUnit\Framework\TestCase;

class CacheStoreTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testTableNameUsesWpdbPrefix(): void
    {
        $wpdb         = $this->makeWpdb('wp_');
        $store        = new CacheStore($wpdb);
        self::assertSame('wp_nginxchampuru', $store->getTable());
    }

    public function testTableNameWithMultisitePrefix(): void
    {
        $wpdb         = $this->makeWpdb('wp_2_');
        $store        = new CacheStore($wpdb);
        self::assertSame('wp_2_nginxchampuru', $store->getTable());
    }

    public function testAddCallsPrepareAndQuery(): void
    {
        $wpdb          = $this->makeWpdb('wp_');
        $wpdb->prepare = fn($sql, ...$args) => vsprintf(str_replace('%s', "'%s'", str_replace('%d', '%d', $sql)), $args);
        $queries       = [];
        $wpdb->query   = function (string $sql) use (&$queries): int { $queries[] = $sql; return 1; };

        $store = new CacheStore($wpdb);
        $store->add('abc123', 42, PageType::Singular, 'https://example.com/post/');

        self::assertCount(1, $queries);
        self::assertStringContainsString('abc123', $queries[0]);
        self::assertStringContainsString('42', $queries[0]);
    }

    public function testGetExpireLimitReturnsFormattedDate(): void
    {
        $wpdb  = $this->makeWpdb('wp_');
        $store = new CacheStore($wpdb);

        $limit = $store->getExpireLimit(3600);
        // ISO形式の日付文字列であることを確認
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $limit);
    }

    private function makeWpdb(string $prefix): object
    {
        $wpdb         = new \stdClass();
        $wpdb->prefix = $prefix;
        $wpdb->prepare = fn($sql, ...$args) => $sql;
        $wpdb->query   = fn() => 1;
        $wpdb->get_results = fn() => [];
        $wpdb->last_error  = '';
        return $wpdb;
    }
}
```

- [ ] **Step 2: テストが失敗することを確認**

```bash
./vendor/bin/phpunit tests/Unit/Cache/CacheStoreTest.php
```

- [ ] **Step 3: CacheStore を実装する**

```php
<?php
// src/Cache/CacheStore.php
declare(strict_types=1);

namespace NginxCacheController\Cache;

use NginxCacheController\Core\PageType;

final class CacheStore
{
    private readonly string $table;

    public function __construct(private readonly \wpdb $wpdb)
    {
        $this->table = $wpdb->prefix . 'nginxchampuru';
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function add(string $key, int $postId, PageType $type, string $url): void
    {
        $sql = $this->wpdb->prepare(
            "REPLACE INTO `{$this->table}` VALUES(%s, %d, %s, %s, CURRENT_TIMESTAMP)",
            $key,
            $postId,
            $type->dbValue(),
            $url,
        );
        $this->wpdb->query($sql);
    }

    /** @return object[] */
    public function getCachedObjects(int $maxExpireSeconds): array
    {
        $limit = $this->getExpireLimit($maxExpireSeconds);
        $sql   = $this->wpdb->prepare(
            "SELECT DISTINCT `cache_id`, `cache_type` AS post_type,
             IFNULL(`cache_url`,'') AS `cache_url`, `cache_saved`
             FROM `{$this->table}` WHERE `cache_saved` > %s",
            $limit,
        );
        return $this->wpdb->get_results($sql);
    }

    /**
     * @return object[] cache_key, cache_id, cache_type, cache_url を持つ行
     */
    public function getKeysForFlush(string $mode, int $id, int $maxExpireSeconds): array
    {
        $limit = $this->getExpireLimit($maxExpireSeconds);

        $sql = match ($mode) {
            'all' => $this->wpdb->prepare(
                "SELECT DISTINCT `cache_key`, `cache_id`, `cache_type`, IFNULL(`cache_url`,'') AS `cache_url`
                 FROM `{$this->table}` WHERE `cache_saved` > %s",
                $limit,
            ),
            'single' => $this->wpdb->prepare(
                "SELECT DISTINCT `cache_key`, `cache_id`, `cache_type`, IFNULL(`cache_url`,'') AS `cache_url`
                 FROM `{$this->table}`
                 WHERE (`cache_id` = %d AND `cache_saved` > %s) OR (`cache_type` = 'is_feed')",
                $id,
                $limit,
            ),
            'almost' => $this->wpdb->prepare(
                "SELECT DISTINCT `cache_key`, `cache_id`, `cache_type`, IFNULL(`cache_url`,'') AS `cache_url`
                 FROM `{$this->table}`
                 WHERE `cache_saved` > %s
                   AND (`cache_id` = %d OR `cache_type` IN ('is_home','is_archive','is_feed','other'))",
                $limit,
                $id,
            ),
            default => null,
        };

        return $sql ? $this->wpdb->get_results($sql) : [];
    }

    public function deleteByKey(string $key): void
    {
        $sql = $this->wpdb->prepare("DELETE FROM `{$this->table}` WHERE `cache_key` = %s", $key);
        $this->wpdb->query($sql);
    }

    /** gmdate を使って UTC で expire limit を計算する（timezone 非依存） */
    public function getExpireLimit(int $maxExpireSeconds): string
    {
        return gmdate('Y-m-d H:i:s', time() - $maxExpireSeconds);
    }
}
```

- [ ] **Step 4: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Cache/CacheStoreTest.php
```
期待: 全テスト PASS

- [ ] **Step 5: コミット**

```bash
git add src/Cache/CacheStore.php tests/Unit/Cache/
git commit -m "feat: add CacheStore with multisite-aware table name"
```

---

## Task 7: SiteConfig（設定解決）

**Files:**
- Create: `src/Multisite/SiteConfig.php`
- Create: `tests/Unit/Multisite/SiteConfigTest.php`

- [ ] **Step 1: テストを書く**

```php
<?php
// tests/Unit/Multisite/SiteConfigTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Multisite;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;
use NginxCacheController\Multisite\SiteConfig;
use PHPUnit\Framework\TestCase;

class SiteConfigTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testResolveUsesSiteOptionFirst(): void
    {
        Functions\when('get_option')
            ->with('nginxchampuru-enable_flush', 0)->justReturn(1);
        Functions\when('get_option')
            ->with('nginxchampuru-cache_expires', [])->justReturn(['is_home' => 1800]);
        Functions\when('get_option')
            ->with('nginxchampuru-publish', 'almost')->justReturn('all');
        Functions\when('get_option')
            ->with('nginxchampuru-comment', 'single')->justReturn('single');
        Functions\when('get_option')
            ->with('nginxchampuru-add_last_modified', 0)->justReturn(0);
        Functions\when('get_site_option')
            ->with('nginxchampuru-network-cache_dir', '/var/cache/nginx')->justReturn('/mnt/cache');
        Functions\when('get_site_option')
            ->with('nginxchampuru-network-cache_levels', '1:2')->justReturn('1:2');
        Functions\when('defined')->justReturn(false);
        Functions\when('file_exists')->justReturn(false);

        $config = SiteConfig::resolve();

        self::assertInstanceOf(CacheConfig::class, $config);
        self::assertTrue($config->flushEnabled);
        self::assertSame('/mnt/cache', $config->cacheDir);
        self::assertSame(['is_home' => 1800], $config->expires);
        self::assertSame(FlushMode::All, $config->publishMode);
    }

    public function testResolveFallsBackToNetworkCacheDir(): void
    {
        Functions\when('get_option')->justReturn(false);
        Functions\when('get_site_option')
            ->with('nginxchampuru-network-cache_dir', '/var/cache/nginx')
            ->justReturn('/network/cache');
        Functions\when('get_site_option')
            ->with('nginxchampuru-network-cache_levels', '1:2')
            ->justReturn('1:2');
        Functions\when('defined')->justReturn(false);
        Functions\when('file_exists')->justReturn(false);

        $config = SiteConfig::resolve();

        self::assertSame('/network/cache', $config->cacheDir);
    }
}
```

- [ ] **Step 2: テストが失敗することを確認**

```bash
./vendor/bin/phpunit tests/Unit/Multisite/SiteConfigTest.php
```

- [ ] **Step 3: SiteConfig を実装する**

```php
<?php
// src/Multisite/SiteConfig.php
declare(strict_types=1);

namespace NginxCacheController\Multisite;

use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;

final class SiteConfig
{
    /**
     * ネットワーク設定（全サイット共通）とサイット設定をマージして CacheConfig を返す。
     * シングルサイットでは get_site_option() = get_option() となるため同じコードパスで動作する。
     */
    public static function resolve(): CacheConfig
    {
        $cacheDir = self::resolveCacheDir();

        return new CacheConfig(
            cacheDir:        $cacheDir,
            cacheLevels:     (string) get_site_option('nginxchampuru-network-cache_levels', '1:2'),
            publishMode:     FlushMode::fromOption((string) get_option('nginxchampuru-publish', 'almost')),
            commentMode:     FlushMode::fromOption((string) get_option('nginxchampuru-comment', 'single')),
            flushEnabled:    (bool) get_option('nginxchampuru-enable_flush', 0),
            addLastModified: (bool) get_option('nginxchampuru-add_last_modified', 0),
            expires:         (array) (get_option('nginxchampuru-cache_expires', []) ?: []),
        );
    }

    private static function resolveCacheDir(): string
    {
        // 定数 NCC_CACHE_DIR が定義されていればそれを優先
        if (defined('NCC_CACHE_DIR') && file_exists(NCC_CACHE_DIR)) {
            return NCC_CACHE_DIR;
        }
        // サイット設定 → ネットワーク設定の順で取得
        $siteDir = (string) get_option('nginxchampuru-cache_dir', '');
        if ($siteDir !== '') {
            return $siteDir;
        }
        return (string) get_site_option('nginxchampuru-network-cache_dir', '/var/cache/nginx');
    }
}
```

- [ ] **Step 4: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Multisite/SiteConfigTest.php
```
期待: 全テスト PASS

- [ ] **Step 5: コミット**

```bash
git add src/Multisite/SiteConfig.php tests/Unit/Multisite/
git commit -m "feat: add SiteConfig for network/site option resolution"
```

---

## Task 8: Plugin（コアクラス）

**Files:**
- Create: `src/Core/Plugin.php`
- Create: `tests/Unit/Core/PluginTest.php`

- [ ] **Step 1: テストを書く**

```php
<?php
// tests/Unit/Core/PluginTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Core;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\CacheConfig;
use NginxCacheController\Core\FlushMode;
use NginxCacheController\Core\Plugin;
use PHPUnit\Framework\TestCase;

class PluginTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testGetInstanceReturnsSameObject(): void
    {
        $a = Plugin::get_instance();
        $b = Plugin::get_instance();
        self::assertSame($a, $b);
    }

    public function testGetExpireReturnsConfiguredValue(): void
    {
        Functions\when('is_home')->justReturn(true);
        Functions\when('is_archive')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);
        Functions\when('is_feed')->justReturn(false);
        Functions\when('apply_filters')->returnArg(2);

        $plugin = Plugin::get_instance();
        // CacheConfig を直接注入してテスト
        $config = new CacheConfig(expires: ['is_home' => 1800]);
        $plugin->setConfigForTest($config);

        self::assertSame(1800, $plugin->get_expire());
    }

    public function testGetCacheKeyReturnsMd5(): void
    {
        Functions\when('has_filter')->justReturn(false);

        $plugin = Plugin::get_instance();
        self::assertSame(md5('https://example.com/'), $plugin->get_cache_key('https://example.com/'));
    }

    public function testGetFlushMethodReturnsEnum(): void
    {
        $plugin = Plugin::get_instance();
        $config = new CacheConfig(publishMode: FlushMode::All);
        $plugin->setConfigForTest($config);

        self::assertSame('all', $plugin->get_flush_method('publish'));
    }
}
```

- [ ] **Step 2: テストが失敗することを確認**

```bash
./vendor/bin/phpunit tests/Unit/Core/PluginTest.php
```

- [ ] **Step 3: Plugin を実装する**

```php
<?php
// src/Core/Plugin.php
declare(strict_types=1);

namespace NginxCacheController\Core;

use NginxCacheController\Cache\CacheStore;
use NginxCacheController\Migration\Migrator;
use NginxCacheController\Multisite\SiteConfig;

final class Plugin
{
    private static ?self $instance = null;

    private string  $version      = '';
    private string  $dbVersion    = '';
    private int     $transientTimeout = 60;
    private CacheConfig $config;

    private function __construct(private readonly \wpdb $wpdb) {}

    public static function get_instance(): static
    {
        if (self::$instance === null) {
            global $wpdb;
            self::$instance = new self($wpdb);
        }
        return self::$instance;
    }

    public function add_hook(): void
    {
        $data          = get_file_data(NGINX_CHAMPURU_FILE, ['version' => 'Version']);
        $this->version = $data['version'];
        $this->dbVersion = (string) get_option('nginxchampuru-db_version', '0');
        $this->config  = SiteConfig::resolve();

        add_action('plugins_loaded', [$this, 'plugins_loaded']);
    }

    public function plugins_loaded(): void
    {
        load_plugin_textdomain(
            'nginxchampuru',
            false,
            dirname(plugin_basename(NGINX_CHAMPURU_FILE)) . '/languages',
        );

        if (version_compare($this->version, $this->dbVersion) > 0) {
            $migrator = new Migrator($this->wpdb, $this->version, $this->dbVersion, $this->getStore()->getTable());
            $migrator->run();
            $this->dbVersion = $this->version;
        }
    }

    public function activation(): void
    {
        $store    = $this->getStore();
        $migrator = new Migrator($this->wpdb, $this->version ?: '3.3.4', $this->dbVersion, $store->getTable());
        $migrator->createTable();
        $migrator->addCaps();
        update_option('nginxchampuru-db_version', $this->version ?: '3.3.4');
    }

    public function is_enable_flush(): bool
    {
        if (defined('WP_CLI') && WP_CLI) {
            return true;
        }
        return $this->config->flushEnabled;
    }

    public function add_last_modified(): bool
    {
        return $this->is_enable_flush() && $this->config->addLastModified;
    }

    public function get_cache_levels(): string
    {
        return $this->config->cacheLevels;
    }

    /** @return string FlushMode の backing value（後方互換のため文字列で返す） */
    public function get_flush_method(string $hook): string
    {
        return match ($hook) {
            'publish' => $this->config->publishMode->value,
            'comment' => $this->config->commentMode->value,
            default   => FlushMode::None->value,
        };
    }

    public function get_expire(): int
    {
        $type = $this->get_post_type();
        return $this->config->expireFor($type);
    }

    /** @return string PageType の dbValue（後方互換のため文字列で返す） */
    public function get_post_type(): string
    {
        return PageType::fromWP()->dbValue();
    }

    public function get_cache_key(?string $url = null): string
    {
        return CacheKey::generate($url ?? $this->get_the_url());
    }

    /** @return string[] キャッシュファイルパスの配列 */
    public function get_cache(string|array $key, ?string $url = null): array
    {
        $keys = (array) $key;

        if (has_filter('nginxchampuru_get_cache')) {
            $resolvedUrl = $url ?? $this->get_the_url();
            return (array) apply_filters('nginxchampuru_get_cache', $keys[0] ?? '', $resolvedUrl);
        }

        return CacheFileResolver::resolveMany($keys, $this->get_cache_dir(), $this->get_cache_levels());
    }

    public function get_cache_dir(): string
    {
        return $this->config->cacheDir;
    }

    public function get_the_url(): string
    {
        $base = preg_replace('#(https?)://([^/]+)/.*$#i', '$1://$2', home_url());
        $uri  = $_SERVER['REQUEST_URI'] ?? '/';
        return (string) apply_filters('nginxchampuru_get_the_url', $base . $uri);
    }

    public function get_plugin_url(): string
    {
        return plugins_url('', NGINX_CHAMPURU_FILE);
    }

    public function get_plugin_dir(): string
    {
        return dirname(NGINX_CHAMPURU_FILE);
    }

    public function add(): void
    {
        if (is_admin() || !$this->is_enable_flush() || $this->get_expire() <= 0) {
            return;
        }

        $postId  = (int) apply_filters('nginxchampuru_get_post_id', is_singular() ? (int) get_the_ID() : 0);
        $this->getStore()->add(
            $this->get_cache_key(),
            $postId,
            PageType::fromWP(),
            $this->get_the_url(),
        );
    }

    public function transientExec(string $callback, mixed ...$params): void
    {
        if (!$this->is_enable_flush()) {
            return;
        }
        if (get_transient('nginxchampuru_flush')) {
            wp_die('Now removing cache. Please try after.');
        }
        set_transient('nginxchampuru_flush', 1, $this->transientTimeout);
        $this->$callback(...$params);
        delete_transient('nginxchampuru_flush');
    }

    public function get_cached_objects(): array
    {
        return $this->getStore()->getCachedObjects($this->config->maxExpire());
    }

    public function flush_this(string $url): void
    {
        if (empty($url)) {
            return;
        }

        do_action('nginxchampuru_flush_cache', $url);

        $id = (int) url_to_postid($url);
        if ($id > 0) {
            $this->flush_cache('single', $id);
            return;
        }

        $key   = $this->get_cache_key($url);
        $files = $this->get_cache($key, $url);
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->getStore()->deleteByKey($key);
    }

    public function flush_cache(string $mode, int $id = 0): void
    {
        $store = $this->getStore();
        $rows  = $store->getKeysForFlush($mode, $id, $this->config->maxExpire());

        $purgeKeys = [];
        foreach ($rows as $row) {
            $url = $row->cache_url ?? '';
            do_action('nginxchampuru_flush_cache', $url);

            $files = $this->get_cache([$row->cache_key], $url);
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            $purgeKeys[] = $row->cache_key;
        }

        foreach ($purgeKeys as $key) {
            $store->deleteByKey($key);
        }
    }

    public function getStore(): CacheStore
    {
        return new CacheStore($this->wpdb);
    }

    /** テスト用: CacheConfig を直接注入する */
    public function setConfigForTest(CacheConfig $config): void
    {
        $this->config = $config;
    }

    /** テスト間でシングルトンをリセットする */
    public static function resetInstanceForTest(): void
    {
        self::$instance = null;
    }
}
```

- [ ] **Step 4: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Core/PluginTest.php
```
期待: 全テスト PASS

- [ ] **Step 5: コミット**

```bash
git add src/Core/Plugin.php tests/Unit/Core/PluginTest.php
git commit -m "feat: add Plugin core class replacing NginxChampuru"
```

---

## Task 9: CachingHeaders

**Files:**
- Create: `src/Http/CachingHeaders.php`
- Create: `tests/Unit/Http/CachingHeadersTest.php`

- [ ] **Step 1: テストを書く**

```php
<?php
// tests/Unit/Http/CachingHeadersTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Http;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\Plugin;
use NginxCacheController\Http\CachingHeaders;
use PHPUnit\Framework\TestCase;

class CachingHeadersTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); Plugin::resetInstanceForTest(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testNocacheHeadersAddsXAccelExpires(): void
    {
        $headers  = ['Cache-Control' => 'no-store'];
        $instance = new CachingHeaders();

        Functions\when('apply_filters')
            ->with('nginxchampuru_nocache_headers', \Mockery::any())
            ->returnArg(2);

        $result = $instance->nocache_headers($headers);

        self::assertArrayHasKey('X-Accel-Expires', $result);
        self::assertSame(0, $result['X-Accel-Expires']);
    }

    public function testNonceLifeIsExtendedWhenCacheIsLonger(): void
    {
        Functions\when('get_option')
            ->with('nginxchampuru-cache_expires', \Mockery::any())
            ->justReturn(['is_home' => 7200]);

        $instance = new CachingHeaders();
        $result   = $instance->nonce_life(3600);

        self::assertSame(7200, $result);
    }

    public function testNonceLifeIsNotReducedBelowOriginal(): void
    {
        Functions\when('get_option')
            ->with('nginxchampuru-cache_expires', \Mockery::any())
            ->justReturn(['is_home' => 600]);

        $instance = new CachingHeaders();
        $result   = $instance->nonce_life(3600);

        self::assertSame(3600, $result);
    }
}
```

- [ ] **Step 2: CachingHeaders を実装する**

```php
<?php
// src/Http/CachingHeaders.php
declare(strict_types=1);

namespace NginxCacheController\Http;

use NginxCacheController\Core\Plugin;

final class CachingHeaders
{
    private const WP_CRON_EXP = 60;

    private readonly string $lastModified;

    public function __construct()
    {
        $this->lastModified = gmdate('D, d M Y H:i:s', time()) . ' GMT';
    }

    public function add_hook(): void
    {
        add_action('wp',                [$this, 'wp']);
        add_action('template_redirect', [$this, 'template_redirect'], 9999);
        add_action('wp_enqueue_scripts', [$this, 'wp_enqueue_scripts']);
        add_filter('wp_get_current_commenter', [$this, 'wp_get_current_commenter'], 9999);
        add_filter('got_rewrite',       '__return_true');
        add_filter('pre_comment_user_ip', [$this, 'pre_comment_user_ip']);
        add_filter('nocache_headers',   [$this, 'nocache_headers']);
        add_filter('nonce_life',        [$this, 'nonce_life']);

        if (!is_admin()) {
            add_action('template_redirect', [$this, 'send_http_header_last_modified']);
            add_action('wp_head',           [$this, 'last_modified_meta_tag']);
        }

        add_action('plugins_loaded', [$this, 'wp_cron_caching']);
    }

    #[\Override]
    public function wp(): void
    {
        global $post;
        if (isset($post) && is_singular() && post_password_required($post->ID)) {
            nocache_headers();
        }
    }

    #[\Override]
    public function template_redirect(): void
    {
        $plugin  = Plugin::get_instance();
        $expire  = $plugin->get_expire();
        $headers = apply_filters('nginxchampuru_caching_headers', ['X-Accel-Expires' => (int) $expire]);

        foreach ($headers as $name => $value) {
            header($name . ': ' . (int) $value);
        }
    }

    #[\Override]
    public function nocache_headers(array $headers): array
    {
        $headers['X-Accel-Expires'] = 0;
        return (array) apply_filters('nginxchampuru_nocache_headers', $headers);
    }

    #[\Override]
    public function nonce_life(int|float $life): int|float
    {
        $expires = get_option('nginxchampuru-cache_expires', [$life]);
        $max     = is_array($expires) && !empty($expires) ? (int) max($expires) : 0;
        return $max > $life ? $max : $life;
    }

    #[\Override]
    public function pre_comment_user_ip(): string
    {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($parts[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }

    #[\Override]
    public function wp_get_current_commenter(array $commenter): array
    {
        return ['comment_author' => '', 'comment_author_email' => '', 'comment_author_url' => ''];
    }

    #[\Override]
    public function wp_enqueue_scripts(): void
    {
        if (is_user_logged_in()) {
            return;
        }
        if (is_singular() && comments_open()) {
            wp_enqueue_script('jquery');
            wp_enqueue_script(
                'js.cookie',
                plugins_url('js/js.cookie.js', NGINX_CHAMPURU_FILE),
                ['jquery'],
                '2.2.0',
                true,
            );
            add_action('wp_print_footer_scripts', [$this, 'wp_print_footer_scripts_admin_ajax']);
        }
        if ($this->isFuturePost() && (!defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON)) {
            wp_enqueue_script('jquery');
            add_action('wp_print_footer_scripts', [$this, 'wp_print_footer_scripts_wp_cron']);
        }
    }

    public function wp_print_footer_scripts_admin_ajax(): void
    {
        $js = sprintf(
            '<script>(function($){$("#author").val(Cookies.get("comment_author_%1$s"));'
            . '$("#email").val(Cookies.get("comment_author_email_%1$s"));'
            . '$("#url").val(Cookies.get("comment_author_url_%1$s"));})(jQuery);</script>',
            COOKIEHASH,
        );
        echo (string) apply_filters('wp_print_footer_scripts_admin_ajax', $js);
    }

    public function wp_print_footer_scripts_wp_cron(): void
    {
        $js = sprintf(
            '<script>(function($){$.get("%s");})(jQuery);</script>',
            esc_url(site_url('wp-cron.php')),
        );
        echo (string) apply_filters('wp_print_footer_scripts_wp_cron', $js);
    }

    public function wp_cron_caching(): void
    {
        if (defined('DOING_CRON') && DOING_CRON) {
            header('X-Accel-Expires: ' . self::WP_CRON_EXP);
        }
        header('X-Cached: ' . gmdate('D, d M Y H:i:s', time()) . ' GMT');
    }

    public function send_http_header_last_modified(): void
    {
        if ($this->shouldSendLastModified()) {
            header("Last-Modified: {$this->lastModified}");
        }
    }

    public function last_modified_meta_tag(): void
    {
        if (!is_feed() && $this->shouldSendLastModified()) {
            echo '<meta http-equiv="Last-Modified" content="' . esc_attr($this->lastModified) . '" />' . "\n";
        }
    }

    private function shouldSendLastModified(): bool
    {
        return function_exists('is_user_logged_in')
            && !is_user_logged_in()
            && Plugin::get_instance()->add_last_modified();
    }

    private function isFuturePost(): bool
    {
        $cron = get_option('cron', []);
        foreach ((array) $cron as $jobs) {
            if (is_array($jobs) && array_key_exists('publish_future_post', $jobs)) {
                return true;
            }
        }
        return false;
    }
}
```

- [ ] **Step 3: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Http/CachingHeadersTest.php
```
期待: 全テスト PASS

- [ ] **Step 4: コミット**

```bash
git add src/Http/CachingHeaders.php tests/Unit/Http/
git commit -m "feat: add CachingHeaders (PHP 8.5 typed, #[Override])"
```

---

## Task 10: FlushCache

**Files:**
- Create: `src/Cache/FlushCache.php`
- Create: `tests/Unit/Cache/FlushCacheTest.php`

- [ ] **Step 1: テストを書く**

```php
<?php
// tests/Unit/Cache/FlushCacheTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Cache;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Cache\FlushCache;
use NginxCacheController\Core\Plugin;
use PHPUnit\Framework\TestCase;

class FlushCacheTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); Plugin::resetInstanceForTest(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testFlushByPostSkipsNonPublishedPost(): void
    {
        $post              = new \stdClass();
        $post->post_status = 'draft';

        Functions\when('get_post')->justReturn($post);

        $instance = new FlushCache();
        // draft 投稿ではフラッシュしない（例外なく静かに終了）
        $instance->flush_by_post(1);
        // アサーション: 例外が発生しなければ OK
        self::assertTrue(true);
    }

    public function testGetPublishStatusList(): void
    {
        $instance = new FlushCache();
        $statuses = $instance->getFlushStatuses();

        self::assertContains('publish', $statuses);
        self::assertContains('inherit', $statuses);
    }
}
```

- [ ] **Step 2: FlushCache を実装する**

```php
<?php
// src/Cache/FlushCache.php
declare(strict_types=1);

namespace NginxCacheController\Cache;

use NginxCacheController\Core\Plugin;

final class FlushCache
{
    public function add_hook(): void
    {
        add_action('template_redirect',      [$this, 'template_redirect'], 0);
        add_action('wp_ajax_flushcache',     [$this, 'wp_ajax_flushcache']);
        add_action('wp_ajax_flushthis',      [$this, 'wp_ajax_flushthis']);
        add_action('publish_future_post',    [$this, 'flush_by_post']);
        add_action('save_post',              [$this, 'flush_by_post']);
        add_action('comment_post',           [$this, 'flush_by_comment']);
        add_action('wp_set_comment_status',  [$this, 'flush_by_comment']);
    }

    /** @return string[] */
    public function getFlushStatuses(): array
    {
        return ['publish', 'inherit'];
    }

    #[\Override]
    public function template_redirect(): void
    {
        if (!is_404()) {
            Plugin::get_instance()->add();
        }
    }

    public function flush_by_post(int $id): void
    {
        $post = get_post($id);
        if (!($post instanceof \WP_Post) || !in_array($post->post_status, $this->getFlushStatuses(), true)) {
            return;
        }

        $plugin = Plugin::get_instance();
        $mode   = $plugin->get_flush_method('publish');
        $this->flush_caches($mode, $id);
    }

    public function flush_by_comment(int $cid): void
    {
        $plugin  = Plugin::get_instance();
        $comment = get_comment($cid);
        if (!($comment instanceof \WP_Comment)) {
            return;
        }
        $mode = $plugin->get_flush_method('comment');
        $this->flush_caches($mode, (int) $comment->comment_post_ID);
    }

    public function flush_caches(string $mode, int $id = 0): void
    {
        $plugin = Plugin::get_instance();
        if (!$plugin->is_enable_flush() || $mode === 'none') {
            return;
        }
        $plugin->transientExec('flush_cache', $mode, $id);
    }

    public function wp_ajax_flushthis(): never
    {
        if (!isset($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'flushthis')) {
            wp_die('Security check');
        }
        if (!current_user_can('flush_cache_single')) {
            wp_die('Permission denied.');
        }

        $url = esc_url_raw($_GET['redirect_to'] ?? '');
        Plugin::get_instance()->transientExec('flush_this', $url);
        wp_safe_redirect($url);
        exit;
    }

    public function wp_ajax_flushcache(): never
    {
        if (!isset($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'flushcache')) {
            wp_die('Security check');
        }
        if (!current_user_can('flush_cache_all')) {
            wp_die('Permission denied.');
        }

        Plugin::get_instance()->transientExec('flush_cache', 'all', 0);
        wp_safe_redirect(esc_url_raw($_GET['redirect_to'] ?? admin_url()));
        exit;
    }
}
```

- [ ] **Step 3: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Cache/FlushCacheTest.php
```
期待: 全テスト PASS

- [ ] **Step 4: コミット**

```bash
git add src/Cache/FlushCache.php tests/Unit/Cache/FlushCacheTest.php
git commit -m "feat: add FlushCache with typed params and never return type"
```

---

## Task 11: NetworkManager

**Files:**
- Create: `src/Multisite/NetworkManager.php`
- Create: `tests/Unit/Multisite/NetworkManagerTest.php`

- [ ] **Step 1: テストを書く**

```php
<?php
// tests/Unit/Multisite/NetworkManagerTest.php
declare(strict_types=1);

namespace NginxCacheController\Tests\Unit\Multisite;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NginxCacheController\Core\Plugin;
use NginxCacheController\Multisite\NetworkManager;
use PHPUnit\Framework\TestCase;

class NetworkManagerTest extends TestCase
{
    protected function setUp(): void    { parent::setUp(); Monkey\setUp(); Plugin::resetInstanceForTest(); }
    protected function tearDown(): void { Monkey\tearDown(); parent::tearDown(); }

    public function testFlushAllSitesDoesNothingOnSingleSite(): void
    {
        Functions\when('is_multisite')->justReturn(false);

        $manager = new NetworkManager();
        $manager->flushAllSites(); // 例外なく終了すれば OK
        self::assertTrue(true);
    }

    public function testFlushAllSitesIteratesEachBlog(): void
    {
        $site1       = new \stdClass();
        $site1->blog_id = 1;
        $site2       = new \stdClass();
        $site2->blog_id = 2;

        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->justReturn([$site1, $site2]);

        $switched = [];
        Functions\when('switch_to_blog')->alias(function (int $id) use (&$switched): void {
            $switched[] = $id;
        });
        Functions\when('restore_current_blog')->justReturn(true);

        // Plugin は flush_cache を呼ぶのでモックが必要
        $plugin = \Mockery::mock(Plugin::class)->makePartial();
        $plugin->shouldReceive('is_enable_flush')->andReturn(true);
        $plugin->shouldReceive('transientExec')->with('flush_cache', 'all', 0)->twice();

        $manager = new NetworkManager($plugin);
        $manager->flushAllSites();

        self::assertSame([1, 2], $switched);
    }
}
```

- [ ] **Step 2: NetworkManager を実装する**

```php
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
```

- [ ] **Step 3: テストが通ることを確認**

```bash
./vendor/bin/phpunit tests/Unit/Multisite/NetworkManagerTest.php
```
期待: 全テスト PASS

- [ ] **Step 4: コミット**

```bash
git add src/Multisite/NetworkManager.php tests/Unit/Multisite/NetworkManagerTest.php
git commit -m "feat: add NetworkManager for cross-site cache flush"
```

---

## Task 12: Admin クラス群

**Files:**
- Create: `src/Admin/AdminPage.php`
- Create: `src/Admin/AdminBar.php`
- Create: `src/Admin/views/admin-panel.php`

- [ ] **Step 1: AdminBar を実装する**

```php
<?php
// src/Admin/AdminBar.php
declare(strict_types=1);

namespace NginxCacheController\Admin;

use NginxCacheController\Core\Plugin;
use NginxCacheController\Multisite\NetworkManager;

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
        $canNet    = current_user_can('manage_network') && is_multisite();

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
```

- [ ] **Step 2: AdminPage を実装する**

```php
<?php
// src/Admin/AdminPage.php
declare(strict_types=1);

namespace NginxCacheController\Admin;

use NginxCacheController\Core\Plugin;
use NginxCacheController\Migration\Migrator;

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
            'administrator',
            'nginx-champuru',
            [$this, 'admin_panel'],
            'none',
            '3',
        );

        add_action('admin_enqueue_scripts',      [$this, 'admin_menu_styles']);
        add_action('admin_print_styles-' . $hook, [$this, 'admin_styles']);
        add_action('admin_head-' . $hook,         [$this, 'admin_head']);
    }

    public function admin_head(): void
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'nginxchampuru-optionsave')) {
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
        require dirname(__DIR__) . '/Admin/views/admin-panel.php';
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
        if (NGINX_CACHE_CONTROLER_BASE_NAME === $file) {
            $links[] = sprintf(
                '<a href="%s">%s</a>',
                esc_url(__('http://wpbooster.net/', 'nginxchampuru')),
                esc_html(__('Make WordPress Site Load Faster', 'nginxchampuru')),
            );
        }
        return $links;
    }
}
```

- [ ] **Step 3: admin-panel.php テンプレートを移植する**

```bash
mkdir -p src/Admin/views
cp includes/admin_panel.php src/Admin/views/admin-panel.php
```

テンプレート内の `global $nginxchampuru;` を以下に変更（ファイル先頭付近）:

```php
// src/Admin/views/admin-panel.php 内で使う変数
// $plugin, $defaultCacheParams, $methods は admin_panel() から渡される
use NginxCacheController\Core\Plugin;
$plugin = Plugin::get_instance();
```

- [ ] **Step 4: コミット**

```bash
git add src/Admin/AdminPage.php src/Admin/AdminBar.php src/Admin/views/
git commit -m "feat: add AdminPage and AdminBar with multisite Flush All Sites button"
```

---

## Task 13: NetworkAdminPage

**Files:**
- Create: `src/Admin/NetworkAdminPage.php`
- Create: `src/Admin/views/network-admin-panel.php`

- [ ] **Step 1: NetworkAdminPage を実装する**

```php
<?php
// src/Admin/NetworkAdminPage.php
declare(strict_types=1);

namespace NginxCacheController\Admin;

use NginxCacheController\Multisite\NetworkManager;

final class NetworkAdminPage
{
    public function add_hook(): void
    {
        add_action('network_admin_menu',   [$this, 'network_admin_menu']);
        add_action('wp_ajax_flush_all_sites', [$this, 'ajax_flush_all_sites']);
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
        add_action('admin_head-' . $hook, [$this, 'admin_head']);
    }

    public function admin_head(): void
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'nginxchampuru-network-optionsave')) {
            return;
        }
        if (!current_user_can('manage_network')) {
            return;
        }

        update_site_option('nginxchampuru-network-cache_dir',      sanitize_text_field($_POST['cache_dir'] ?? '/var/cache/nginx'));
        update_site_option('nginxchampuru-network-cache_levels',   sanitize_text_field($_POST['cache_levels'] ?? '1:2'));

        $expires = [];
        foreach (['is_home', 'is_archive', 'is_singular', 'is_feed', 'other'] as $key) {
            $expires[$key] = isset($_POST['expires'][$key]) ? (int) $_POST['expires'][$key] : 0;
        }
        update_site_option('nginxchampuru-network-default_expires', $expires);
        update_site_option('nginxchampuru-network-flush_enabled',   (int) ($_POST['network_flush_enabled'] ?? 0));

        wp_safe_redirect(network_admin_url('admin.php?page=nginx-champuru-network&message=true'));
        exit;
    }

    public function network_admin_panel(): void
    {
        echo '<div class="wrap">';
        require dirname(__DIR__) . '/Admin/views/network-admin-panel.php';
        echo '</div>';
    }

    public function ajax_flush_all_sites(): never
    {
        if (!isset($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'flush_all_sites')) {
            wp_die('Security check');
        }
        if (!current_user_can('manage_network')) {
            wp_die('Permission denied.');
        }

        (new NetworkManager())->flushAllSites();
        wp_safe_redirect(esc_url_raw($_GET['redirect_to'] ?? network_admin_url()));
        exit;
    }
}
```

- [ ] **Step 2: ネットワーク管理テンプレートを作成する**

```php
<?php
// src/Admin/views/network-admin-panel.php
declare(strict_types=1);

use NginxCacheController\Core\Plugin;

$cacheDir    = get_site_option('nginxchampuru-network-cache_dir', '/var/cache/nginx');
$cacheLevels = get_site_option('nginxchampuru-network-cache_levels', '1:2');
$expires     = get_site_option('nginxchampuru-network-default_expires', []);
$message     = isset($_GET['message']);
?>
<h1><?php esc_html_e('Nginx Cache — Network Settings', 'nginxchampuru'); ?></h1>
<?php if ($message): ?>
<div class="updated"><p><?php esc_html_e('Settings saved.', 'nginxchampuru'); ?></p></div>
<?php endif; ?>
<form method="post">
    <?php wp_nonce_field('nginxchampuru-network-optionsave', 'nonce'); ?>
    <table class="form-table">
        <tr>
            <th><?php esc_html_e('Cache Directory', 'nginxchampuru'); ?></th>
            <td><input type="text" name="cache_dir" value="<?php echo esc_attr($cacheDir); ?>" class="regular-text" /></td>
        </tr>
        <tr>
            <th><?php esc_html_e('Cache Levels', 'nginxchampuru'); ?></th>
            <td><input type="text" name="cache_levels" value="<?php echo esc_attr($cacheLevels); ?>" class="small-text" /></td>
        </tr>
        <tr>
            <th><?php esc_html_e('Default Cache Expires (seconds)', 'nginxchampuru'); ?></th>
            <td>
                <?php foreach (['is_home' => 'Home', 'is_archive' => 'Archives', 'is_singular' => 'Singular', 'is_feed' => 'Feed', 'other' => 'Other'] as $key => $label): ?>
                <label><?php echo esc_html($label); ?>:
                    <input type="number" name="expires[<?php echo esc_attr($key); ?>]"
                           value="<?php echo esc_attr($expires[$key] ?? 86400); ?>" min="0" />
                </label><br>
                <?php endforeach; ?>
            </td>
        </tr>
    </table>
    <p class="submit">
        <input type="submit" class="button-primary" value="<?php esc_attr_e('Save Changes', 'nginxchampuru'); ?>" />
    </p>
</form>
```

- [ ] **Step 3: コミット**

```bash
git add src/Admin/NetworkAdminPage.php src/Admin/views/network-admin-panel.php
git commit -m "feat: add NetworkAdminPage for multisite network settings"
```

---

## Task 14: NginxCommand（WP-CLI）

**Files:**
- Create: `src/Cli/NginxCommand.php`

- [ ] **Step 1: NginxCommand を実装する**

```php
<?php
// src/Cli/NginxCommand.php
declare(strict_types=1);

namespace NginxCacheController\Cli;

use NginxCacheController\Core\Plugin;

/**
 * Manages Nginx reverse proxy cache.
 */
final class NginxCommand extends \WP_CLI_Command
{
    /**
     * Flushes the Nginx cache.
     *
     * ## OPTIONS
     *
     * [--cache=<url>]
     * : URL of specific page to flush. If omitted, flushes all caches.
     *
     * ## EXAMPLES
     *
     *     wp nginx flush
     *     wp nginx flush --cache=https://example.com/my-post/
     *
     * @when after_wp_load
     */
    public function flush(array $args, array $assocArgs): void
    {
        $plugin = Plugin::get_instance();

        if (isset($assocArgs['cache'])) {
            $url = esc_url_raw($assocArgs['cache']);
            $plugin->flush_this($url);
            \WP_CLI::success("Flushed cache for: {$url}");
        } else {
            $plugin->flush_cache('all', 0);
            \WP_CLI::success('Flushed all caches.');
        }
    }

    /**
     * Lists cached URLs.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format. Options: table, csv, json. Default: table.
     *
     * ## EXAMPLES
     *
     *     wp nginx list
     *     wp nginx list --format=json
     *
     * @when after_wp_load
     */
    public function list(array $args, array $assocArgs): void
    {
        $plugin  = Plugin::get_instance();
        $objects = $plugin->get_cached_objects();
        $format  = $assocArgs['format'] ?? 'table';

        $items = array_map(static fn(object $o) => [
            'cache_id'   => $o->cache_id,
            'post_type'  => $o->post_type,
            'cache_url'  => $o->cache_url,
            'cache_saved' => $o->cache_saved,
        ], $objects);

        \WP_CLI\Utils\format_items($format, $items, ['cache_id', 'post_type', 'cache_url', 'cache_saved']);
    }
}
```

- [ ] **Step 2: コミット**

```bash
git add src/Cli/NginxCommand.php
git commit -m "feat: add NginxCommand WP-CLI (wp nginx flush / list)"
```

---

## Task 15: Bootstrap（nginx-champuru.php 更新）と uninstall.php

**Files:**
- Modify: `nginx-champuru.php`
- Modify: `uninstall.php`

- [ ] **Step 1: nginx-champuru.php を書き換える**

```php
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

declare(strict_types=1);

define('NGINX_CHAMPURU_FILE',              __FILE__);
define('NGINX_CACHE_CONTROLER_URL',        plugins_url('', __FILE__));
define('NGINX_CACHE_CONTROLER_BASE_NAME',  plugin_basename(__FILE__));

// Composer が使える環境では vendor/autoload.php を優先する
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix  = 'NginxCacheController\\';
        $baseDir = __DIR__ . '/src/';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $file = $baseDir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    });
}

// 後方互換: NginxChampuru クラス名を Plugin に alias する
class_alias(\NginxCacheController\Core\Plugin::class, 'NginxChampuru');

use NginxCacheController\Admin\AdminBar;
use NginxCacheController\Admin\AdminPage;
use NginxCacheController\Admin\NetworkAdminPage;
use NginxCacheController\Cache\FlushCache;
use NginxCacheController\Core\Plugin;
use NginxCacheController\Http\CachingHeaders;
use NginxCacheController\Multisite\NetworkManager;

global $nginxchampuru;

$nginxchampuru = Plugin::get_instance();
$nginxchampuru->add_hook();

register_activation_hook(__FILE__, [$nginxchampuru, 'activation']);

// マルチサイット: 新サイット追加時にテーブルを作成する
if (is_multisite()) {
    add_action('wpmu_new_blog', static function (int $blogId): void {
        (new NetworkManager())->createTableForSite($blogId);
    });
}

(new CachingHeaders())->add_hook();
(new FlushCache())->add_hook();
(new AdminPage())->add_hook();
(new AdminBar())->add_hook();

if (is_multisite()) {
    (new NetworkAdminPage())->add_hook();
}

if (defined('WP_CLI') && WP_CLI) {
    \WP_CLI::add_command('nginx', \NginxCacheController\Cli\NginxCommand::class);
}
```

- [ ] **Step 2: uninstall.php を書き換える**

```php
<?php
// uninstall.php
declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// autoloader
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix  = 'NginxCacheController\\';
        $baseDir = __DIR__ . '/src/';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $file = $baseDir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    });
}

global $wpdb;

if (is_multisite()) {
    foreach (get_sites(['number' => 0, 'fields' => 'ids']) as $blogId) {
        switch_to_blog((int) $blogId);
        $table = $wpdb->prefix . 'nginxchampuru';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
        delete_option('nginxchampuru-db_version');
        delete_option('nginxchampuru-cache_expires');
        delete_option('nginxchampuru-enable_flush');
        delete_option('nginxchampuru-cache_dir');
        delete_option('nginxchampuru-cache_levels');
        delete_option('nginxchampuru-publish');
        delete_option('nginxchampuru-comment');
        delete_option('nginxchampuru-add_last_modified');
        restore_current_blog();
    }
    delete_site_option('nginxchampuru-network-cache_dir');
    delete_site_option('nginxchampuru-network-cache_levels');
    delete_site_option('nginxchampuru-network-default_expires');
    delete_site_option('nginxchampuru-network-flush_enabled');
} else {
    $table = $wpdb->prefix . 'nginxchampuru';
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
    delete_option('nginxchampuru-db_version');
    delete_option('nginxchampuru-cache_expires');
    delete_option('nginxchampuru-enable_flush');
    delete_option('nginxchampuru-cache_dir');
    delete_option('nginxchampuru-cache_levels');
    delete_option('nginxchampuru-publish');
    delete_option('nginxchampuru-comment');
    delete_option('nginxchampuru-add_last_modified');
}
```

- [ ] **Step 3: テストスイートを全件実行して確認**

```bash
./vendor/bin/phpunit --testdox
```
期待: 全テスト PASS、FAIL 0

- [ ] **Step 4: コミット**

```bash
git add nginx-champuru.php uninstall.php
git commit -m "feat: update bootstrap with autoloader, class_alias, multisite hooks"
```

---

## Task 16: 旧ファイルの削除

**Files:**
- Delete: `includes/caching.class.php`
- Delete: `includes/flush-cache.class.php`
- Delete: `includes/admin.class.php`
- Delete: `includes/admin_panel.php`
- Delete: `includes/wp-cli.php`
- Delete: `includes/class-addrewriterules.php`

- [ ] **Step 1: テストが全件 PASS であることを確認してから削除**

```bash
./vendor/bin/phpunit
```
全テスト PASS を確認した後:

```bash
git rm includes/caching.class.php includes/flush-cache.class.php \
        includes/admin.class.php includes/admin_panel.php \
        includes/wp-cli.php includes/class-addrewriterules.php
```

- [ ] **Step 2: `includes/` ディレクトリが空になっていないか確認**

```bash
ls includes/
```
js/, css/ などアセットが残る場合は削除しない。PHP ファイルのみ削除。

- [ ] **Step 3: コミット**

```bash
git add -A
git commit -m "chore: remove legacy includes/ PHP files (replaced by src/)"
```

---

## Task 17: カバレッジ確認

- [ ] **Step 1: カバレッジレポートを生成する**

```bash
./vendor/bin/phpunit --coverage-text --coverage-html coverage/
```

- [ ] **Step 2: カバレッジが 80% 未満のクラスを特定する**

出力の `Lines:` 行を確認。80% 未満のクラスにテストを追加する。

優先クラス:
- `src/Cache/CacheStore.php` — `getKeysForFlush()` の各 mode 分岐
- `src/Core/Plugin.php` — `flush_cache()` と `flush_this()`
- `src/Migration/Migrator.php` — `run()` の実行パス

- [ ] **Step 3: 不足しているテストを追加してコミット**

```bash
git add tests/
git commit -m "test: increase coverage to 80%+"
```

---

## 完了チェックリスト

- [ ] `./vendor/bin/phpunit` — 全テスト PASS
- [ ] `php -l nginx-champuru.php` および `php -l src/**/*.php` — Syntax error なし
- [ ] WordPress 環境で有効化 → 管理画面 → Nginx Cache ページが表示される
- [ ] 投稿を公開 → キャッシュがフラッシュされる
- [ ] マルチサイット環境で有効化 → Network Admin に Nginx Cache が表示される
- [ ] `wp nginx list` → キャッシュ一覧が表示される
- [ ] `wp nginx flush` → 全キャッシュがフラッシュされる
- [ ] 旧フィルター `nginxchampuru_get_post_type` が引き続き動作する
