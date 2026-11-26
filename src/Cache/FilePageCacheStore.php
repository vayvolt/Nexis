<?php

declare(strict_types=1);

namespace Nexis\Cache;

use Nexis\Site\SiteId;
use Nexis\Support\Clock;
use Nexis\Support\Uuid;
use PDO;

/** Default store: metadata in `cache_pages` (PDO), bodies as files under storage/cache/pages. */
final class FilePageCacheStore implements PageCacheStore
{
    public function __construct(
        private PDO $pdo,
        private Clock $clock,
        private string $storagePath,
    ) {
    }

    public function get(SiteId $siteId, string $cacheKey): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT body_hash, expires_at FROM cache_pages
             WHERE site_id = :site_id AND cache_key = :cache_key LIMIT 1',
        );
        $stmt->execute(['site_id' => $siteId->value, 'cache_key' => $cacheKey]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $expires = $row['expires_at'] ?? null;
        if (is_string($expires) && $expires !== '') {
            $expiresAt = new \DateTimeImmutable($expires, new \DateTimeZone('UTC'));
            if ($expiresAt < $this->clock->now()) {
                $this->forget($siteId, $cacheKey);

                return null;
            }
        }

        $file = $this->filePath($siteId, (string) $row['body_hash']);
        if (!is_file($file)) {
            $this->forget($siteId, $cacheKey);

            return null;
        }
        $body = file_get_contents($file);

        return is_string($body) ? $body : null;
    }

    public function put(SiteId $siteId, string $cacheKey, string $html, int $ttlSeconds): void
    {
        $hash = hash('sha256', $html);
        $dir = dirname($this->filePath($siteId, $hash));
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        file_put_contents($this->filePath($siteId, $hash), $html);

        $now = $this->clock->now();
        $expires = $now->modify('+' . $ttlSeconds . ' seconds');
        $params = [
            'id' => Uuid::v7(),
            'site_id' => $siteId->value,
            'cache_key' => $cacheKey,
            'body_hash' => $hash,
            'stored_at' => $now->format('Y-m-d H:i:s.v'),
            'expires_at' => $expires->format('Y-m-d H:i:s.v'),
        ];
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $sql = 'INSERT INTO cache_pages (id, site_id, cache_key, body_hash, stored_at, expires_at)
                    VALUES (:id, :site_id, :cache_key, :body_hash, :stored_at, :expires_at)
                    ON CONFLICT(site_id, cache_key) DO UPDATE SET
                       body_hash = excluded.body_hash,
                       stored_at = excluded.stored_at,
                       expires_at = excluded.expires_at';
        } else {
            $sql = 'INSERT INTO cache_pages (id, site_id, cache_key, body_hash, stored_at, expires_at)
                    VALUES (:id, :site_id, :cache_key, :body_hash, :stored_at, :expires_at)
                    ON DUPLICATE KEY UPDATE
                       body_hash = VALUES(body_hash),
                       stored_at = VALUES(stored_at),
                       expires_at = VALUES(expires_at)';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function invalidateSite(SiteId $siteId): void
    {
        $stmt = $this->pdo->prepare('SELECT body_hash FROM cache_pages WHERE site_id = :site_id');
        $stmt->execute(['site_id' => $siteId->value]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $hash) {
            if (is_string($hash)) {
                $file = $this->filePath($siteId, $hash);
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
        $del = $this->pdo->prepare('DELETE FROM cache_pages WHERE site_id = :site_id');
        $del->execute(['site_id' => $siteId->value]);
    }

    public function forget(SiteId $siteId, string $cacheKey): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT body_hash FROM cache_pages WHERE site_id = :site_id AND cache_key = :cache_key LIMIT 1',
        );
        $stmt->execute(['site_id' => $siteId->value, 'cache_key' => $cacheKey]);
        $hash = $stmt->fetchColumn();
        if (is_string($hash)) {
            $file = $this->filePath($siteId, $hash);
            if (is_file($file)) {
                unlink($file);
            }
        }
        $del = $this->pdo->prepare(
            'DELETE FROM cache_pages WHERE site_id = :site_id AND cache_key = :cache_key',
        );
        $del->execute(['site_id' => $siteId->value, 'cache_key' => $cacheKey]);
    }

    private function filePath(SiteId $siteId, string $bodyHash): string
    {
        return $this->storagePath
            . DIRECTORY_SEPARATOR . $siteId->value
            . DIRECTORY_SEPARATOR . $bodyHash . '.html';
    }
}
