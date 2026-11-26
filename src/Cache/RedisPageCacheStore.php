<?php

declare(strict_types=1);

namespace Nexis\Cache;

use Nexis\Site\SiteId;
use Psr\Log\LoggerInterface;

/**
 * Redis-backed page cache. Keys:
 * - body: `{prefix}pc:{siteId}:{cacheKey}` (SETEX, expires by TTL)
 * - index: `{prefix}pc:site:{siteId}` (SET of cacheKeys, used by invalidateSite)
 *
 * Reads/writes are fail-soft (miss / skip + warning) so a Redis outage cannot take pages down.
 * forget/invalidateSite propagate errors so stale content is not silently kept.
 */
final class RedisPageCacheStore implements PageCacheStore
{
    public function __construct(
        private RedisClient $redis,
        private string $prefix = 'nexis:',
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function get(SiteId $siteId, string $cacheKey): ?string
    {
        try {
            return $this->redis->get($this->bodyKey($siteId, $cacheKey));
        } catch (\Throwable $e) {
            $this->logger?->warning('Redis page cache get failed', ['exception' => $e]);

            return null;
        }
    }

    public function put(SiteId $siteId, string $cacheKey, string $html, int $ttlSeconds): void
    {
        try {
            $this->redis->setex($this->bodyKey($siteId, $cacheKey), max(1, $ttlSeconds), $html);
            $this->redis->sAdd($this->indexKey($siteId), $cacheKey);
        } catch (\Throwable $e) {
            $this->logger?->warning('Redis page cache put failed', ['exception' => $e]);
        }
    }

    public function forget(SiteId $siteId, string $cacheKey): void
    {
        $this->redis->del($this->bodyKey($siteId, $cacheKey));
        $this->redis->sRem($this->indexKey($siteId), $cacheKey);
    }

    public function invalidateSite(SiteId $siteId): void
    {
        $index = $this->indexKey($siteId);
        $keys = [];
        foreach ($this->redis->sMembers($index) as $cacheKey) {
            $keys[] = $this->bodyKey($siteId, $cacheKey);
        }
        $keys[] = $index;
        $this->redis->del(...$keys);
    }

    private function bodyKey(SiteId $siteId, string $cacheKey): string
    {
        return $this->prefix . 'pc:' . $siteId->value . ':' . $cacheKey;
    }

    private function indexKey(SiteId $siteId): string
    {
        return $this->prefix . 'pc:site:' . $siteId->value;
    }
}
