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
