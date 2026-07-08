# Nginx Cache Controller — PHP 8.5 対応 & マルチサイット対応 設計仕様

**Date:** 2026-06-10  
**Plugin version target:** 4.0.0  
**PHP requirement:** 8.1+ (8.5 で fully validated)  
**WordPress requirement:** 5.0+ (multisite 含む)

---

## 1. 目標

1. **PHP 8.5 完全対応（aggressive）** — enum / readonly / match / union types / constructor property promotion / `#[\Override]` を積極採用。Deprecated 警告・Fatal Error をゼロにする。
2. **WordPress マルチサイット対応（レベル C）** — ネットワーク共通設定 + サイトごとの設定上書き + ネットワーク管理者による全サイト横断フラッシュ。サブディレクトリ型・サブドメイン型の両方をサポート。
3. **後方互換の維持** — 既存のフィルター名・アクション名・WP-CLI コマンド名・オプション名を変更しない。既存ユーザーのデータはマイグレーションで引き継ぐ。

---

## 2. ディレクトリ構成

```
nginx-champuru.php              # ブートストラップのみ（エントリポイント）
uninstall.php                   # ネットワーク全サイトのテーブルを削除するよう拡張
src/
  Core/
    Plugin.php                  # メインクラス（NginxChampuru を置き換え）
    CacheConfig.php             # readonly value object（設定保持）
    CacheKey.php                # キャッシュキー生成
    CacheFileResolver.php       # ディレクトリ・ファイルパス解決
    PageType.php                # enum（home/archive/singular/feed/other）
    FlushMode.php               # enum（none/single/almost/all）
  Http/
    CachingHeaders.php          # X-Accel-Expires ヘッダー送信
  Cache/
    FlushCache.php              # フラッシュトリガー管理
    CacheStore.php              # DB 操作（ブログごとのテーブル）
  Admin/
    AdminPage.php               # サイト管理画面
    NetworkAdminPage.php        # ネットワーク管理画面（新規）
    AdminBar.php                # 管理バーボタン
  Multisite/
    NetworkManager.php          # ネットワーク全体フラッシュ（新規）
    SiteConfig.php              # サイト設定（ネットワークデフォルト + 上書き）（新規）
  Cli/
    NginxCommand.php            # WP-CLI（コマンド名は `wp nginx` のまま）
  Migration/
    Migrator.php                # DBスキーマ・オプション移行
includes/                       # 既存ファイルは削除（src/ に統合）
```

オートロードは `nginx-champuru.php` 内の `spl_autoload_register` で `src/` を `NginxCacheController\` 名前空間にマップする。Composer 非依存で動作させる。

---

## 3. PHP 8.5 設計

### 3.1 enum

```php
namespace NginxCacheController\Core;

enum FlushMode: string {
    case None   = 'none';
    case Single = 'single';
    case Almost = 'almost';
    case All    = 'all';

    public static function fromOption(string $value): self {
        return self::tryFrom($value) ?? self::None;
    }
}

enum PageType: string {
    case Home     = 'home';
    case Archive  = 'archive';
    case Singular = 'singular';
    case Feed     = 'feed';
    case Other    = 'other';
}
```

### 3.2 readonly value object（CacheConfig）

```php
namespace NginxCacheController\Core;

final class CacheConfig {
    public function __construct(
        public readonly string    $cacheDir        = '/var/cache/nginx',
        public readonly string    $cacheLevels      = '1:2',
        public readonly FlushMode $publishMode      = FlushMode::Almost,
        public readonly FlushMode $commentMode      = FlushMode::Single,
        public readonly bool      $flushEnabled     = false,
        public readonly bool      $addLastModified  = false,
        public readonly array     $expires          = [],
    ) {}

    public function withExpires(array $expires): self {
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
}
```

### 3.3 match 式（Migrator — fall-through 排除）

既存の `switch(true)` + `break` なし構造を、バージョン別マイグレーションメソッドの配列 + `match` で置き換える。

```php
private function getPendingMigrations(string $dbVersion): array {
    $all = ['1.1.5', '1.2.1', '1.4.2'];
    return array_filter($all, fn($v) => version_compare($dbVersion, $v, '<'));
}

private function runMigration(string $version): void {
    match($version) {
        '1.1.5' => $this->migrate115(),
        '1.2.1' => $this->migrate121(),
        '1.4.2' => $this->migrate142(),
    };
}
```

### 3.4 型宣言方針

- 全 public / protected メソッドにパラメータ型・戻り値型を宣言する
- `void`, `bool`, `int`, `string`, `array`, `?string` などを適切に使用
- WordPress オブジェクト（`WP_Post` 等）には `WP_Post|int|false` のような union types を使用
- `#[\Override]` 属性をフック実装メソッドに付与

---

## 4. マルチサイット設計

### 4.1 設定の階層構造

| 設定項目 | 保存場所 | API |
|---------|---------|-----|
| `cache_dir` | ネットワーク設定 | `get_site_option()` |
| `cache_levels` | ネットワーク設定 | `get_site_option()` |
| `default_expires` | ネットワーク設定 | `get_site_option()` |
| `network_flush_enabled` | ネットワーク設定 | `get_site_option()` |
| `cache_expires` | サイト設定 | `get_option()` |
| `enable_flush` | サイト設定 | `get_option()` |
| `publish_mode` | サイト設定 | `get_option()` |
| `comment_mode` | サイト設定 | `get_option()` |
| `add_last_modified` | サイト設定 | `get_option()` |

サイト設定が未設定の場合はネットワーク設定のデフォルト値を継承する。`SiteConfig::resolve()` がこの優先順位を実装する。

シングルサイトの場合は `get_site_option()` と `get_option()` が同等になるため、同じコードパスで動作する。

### 4.2 DB テーブル

WordPress 標準の `$wpdb->prefix` を使用する。

```
シングルサイト:    wp_nginxchampuru
マルチサイット:    wp_nginxchampuru        (blog_id=1)
                   wp_2_nginxchampuru      (blog_id=2)
                   wp_3_nginxchampuru      (blog_id=3)
```

`CacheStore` は常に `$wpdb->prefix` を参照するため、`switch_to_blog()` の後に呼べば自動的に正しいテーブルを参照する。`switch_to_blog()` は `NetworkManager` 内でのみ使用し、他のクラスは意識しない。

### 4.3 アクティベーション

- シングルサイト: 従来通り `register_activation_hook`
- マルチサイット: `wpmu_new_blog` アクションで新サイト追加時にテーブルを自動作成
- ネットワーク有効化（"Network Activate"）: `wp_is_large_network()` を考慮し、サイト数が多い場合はバックグラウンドで順次作成

### 4.4 アンインストール

`uninstall.php` でマルチサイットの全サイトテーブルを削除する。

```php
if (is_multisite()) {
    foreach (get_sites(['number' => 0, 'fields' => 'ids']) as $blogId) {
        switch_to_blog($blogId);
        // テーブル削除
        restore_current_blog();
    }
}
```

### 4.5 管理バーの拡張

| ロール | 表示されるボタン |
|--------|----------------|
| ネットワーク管理者 | Flush All Caches / Flush This Page / **Flush All Sites**（新規） |
| サイト管理者 | Flush All Caches / Flush This Page |
| 編集者 | Flush All Caches / Flush This Page |
| 著者 | Flush This Page |

`Flush All Sites` は `manage_network` ケイパビリティを確認する。

### 4.6 NetworkManager

```php
namespace NginxCacheController\Multisite;

final class NetworkManager {
    public function flushAllSites(): void {
        if (!is_multisite()) return;

        $sites = get_sites(['number' => 0]);
        foreach ($sites as $site) {
            switch_to_blog($site->blog_id);
            $this->flushCache->flush(FlushMode::All);
            restore_current_blog();
        }
    }
}
```

---

## 5. 後方互換の保証

### 5.1 フィルター・アクション名（変更なし）

```
nginxchampuru_get_post_type
nginxchampuru_get_post_id
nginxchampuru_get_the_url
nginxchampuru_get_reverse_proxy_key
nginxchampuru_get_cache
nginxchampuru_caching_headers
nginxchampuru_nocache_headers
nginxchampuru_flush_cache
```

### 5.2 WP-CLI コマンド名（変更なし）

```
wp nginx flush [--cache=<url>]
wp nginx list [--format=csv|json]
```

### 5.3 オプション名（変更なし）

```
nginxchampuru-db_version
nginxchampuru-cache_expires
nginxchampuru-enable_flush
nginxchampuru-cache_dir
nginxchampuru-cache_levels
nginxchampuru-publish
nginxchampuru-comment
nginxchampuru-add_last_modified
```

### 5.4 新規追加のネットワークオプション名

```
nginxchampuru-network-cache_dir
nginxchampuru-network-cache_levels
nginxchampuru-network-default_expires
nginxchampuru-network-flush_enabled
```

---

## 6. マイグレーション戦略

`Migrator` クラスが `plugins_loaded` 時に DB バージョンを確認し、必要なマイグレーションを順番に実行する。

- 既存の `wp_nginxchampuru` テーブルはそのまま引き継ぐ（スキーマ変更なし）
- オプション値は既存のキー名のまま読み書きするため移行不要
- マルチサイット新規有効化時は `Migrator::activateForSite(int $blogId)` を呼ぶ

---

## 7. テスト方針

- PHPUnit でユニットテストを追加（`tests/` ディレクトリ）
- `CacheConfig`, `FlushMode`, `PageType`, `CacheKey`, `Migrator` を優先的にカバー
- マルチサイットのテストは `WP_UnitTestCase` のマルチサイットフラグを使用
- 目標カバレッジ: 80%+

---

## 8. 実装順序（推奨）

1. `src/Core/` の enum と value object
2. `Migration/Migrator` （既存テストで安全性を確認）
3. `Cache/CacheStore` （マルチサイット対応 DB 操作）
4. `Core/Plugin` （既存 `NginxChampuru` の置き換え）
5. `Http/CachingHeaders` + `Cache/FlushCache`
6. `Multisite/SiteConfig` + `Multisite/NetworkManager`
7. `Admin/NetworkAdminPage` + `Admin/AdminBar` の拡張
8. `Cli/NginxCommand`
9. `uninstall.php` の更新
10. テスト追加・カバレッジ確認
