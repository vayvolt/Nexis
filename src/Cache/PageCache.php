<?php

declare(strict_types=1);

namespace Nexis\Cache;

use Nexis\Site\SiteId;

/** Application-facing full-page cache; delegates to a {@see PageCacheStore} (file/PDO or Redis). */
final class PageCache
{
    public function __construct(
        private PageCacheStore $store,
        private int $ttlSeconds = 3600,
    ) {
    }

    public function key(string $locale, string $path, string $payloadHash): string
    {
        return hash('sha256', $locale . '|' . $path . '|' . $payloadHash);
    }

    public function get(SiteId $siteId, string $cacheKey): ?string
    {
        return $this->store->get($siteId, $cacheKey);
    }

    public function put(SiteId $siteId, string $cacheKey, string $html): void
    {
        $this->store->put($siteId, $cacheKey, $html, $this->ttlSeconds);
    }

    public function invalidateSite(SiteId $siteId): void
    {
        $this->store->invalidateSite($siteId);
    }

    public function forget(SiteId $siteId, string $cacheKey): void
    {
        $this->store->forget($siteId, $cacheKey);
    }
}
