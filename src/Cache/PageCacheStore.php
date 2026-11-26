<?php

declare(strict_types=1);

namespace Nexis\Cache;

use Nexis\Site\SiteId;

/**
 * Storage backend for the full-page cache. Use {@see PageCache} as the application-facing facade.
 */
interface PageCacheStore
{
    public function get(SiteId $siteId, string $cacheKey): ?string;

    public function put(SiteId $siteId, string $cacheKey, string $html, int $ttlSeconds): void;

    public function forget(SiteId $siteId, string $cacheKey): void;

    public function invalidateSite(SiteId $siteId): void;
}
