<?php

declare(strict_types=1);

namespace Nexis\Tests\Cache;

use Nexis\Cache\PageCache;
use Nexis\Cache\RedisPageCacheStore;
use Nexis\Site\SiteId;
use Nexis\Support\Uuid;
use Nexis\Tests\Support\InMemoryRedisClient;
use PHPUnit\Framework\TestCase;

final class RedisPageCacheStoreTest extends TestCase
{
    public function testPutGetForgetAndInvalidateSite(): void
    {
        $redis = new InMemoryRedisClient();
        $store = new RedisPageCacheStore($redis, 'test:');
        $a = new SiteId(Uuid::v7());
        $b = new SiteId(Uuid::v7());

        self::assertNull($store->get($a, 'k1'));
        $store->put($a, 'k1', '<html>1</html>', 120);
        $store->put($a, 'k2', '<html>2</html>', 120);
        $store->put($b, 'k1', '<html>b</html>', 120);

        self::assertSame('<html>1</html>', $store->get($a, 'k1'));
        self::assertSame('<html>b</html>', $store->get($b, 'k1'));
        self::assertSame(120, $redis->ttls['test:pc:' . $a->value . ':k1']);
        self::assertEqualsCanonicalizing(['k1', 'k2'], $redis->sMembers('test:pc:site:' . $a->value));

        $store->forget($a, 'k1');
        self::assertNull($store->get($a, 'k1'));
        self::assertSame('<html>2</html>', $store->get($a, 'k2'));
        self::assertSame(['k2'], $redis->sMembers('test:pc:site:' . $a->value));

        $store->invalidateSite($a);
        self::assertNull($store->get($a, 'k2'));
        self::assertSame([], $redis->sMembers('test:pc:site:' . $a->value));
        self::assertSame('<html>b</html>', $store->get($b, 'k1'));
    }

    public function testFacadePassesTtlToStore(): void
    {
        $redis = new InMemoryRedisClient();
        $cache = new PageCache(new RedisPageCacheStore($redis, 'p:'), 90);
        $site = new SiteId(Uuid::v7());
        $key = $cache->key('de', '/', 'snap');

        $cache->put($site, $key, '<html>x</html>');

        self::assertSame('<html>x</html>', $cache->get($site, $key));
        self::assertSame(90, $redis->ttls['p:pc:' . $site->value . ':' . $key]);
    }

    public function testReadAndWriteFailuresAreFailSoft(): void
    {
        $store = new RedisPageCacheStore(new class extends InMemoryRedisClient {
            public function get(string $key): ?string
            {
                throw new \RuntimeException('down');
            }

            public function setex(string $key, int $ttlSeconds, string $value): void
            {
                throw new \RuntimeException('down');
            }
        });
        $site = new SiteId(Uuid::v7());

        $store->put($site, 'k', 'x', 60);
        self::assertNull($store->get($site, 'k'));
    }
}
