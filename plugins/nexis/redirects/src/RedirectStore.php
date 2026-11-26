<?php

declare(strict_types=1);

namespace Nexis\Plugins\Redirects;

use Nexis\Support\Uuid;
use PDO;

/**
 * Thin DB access for redirects, shared by the HTML admin and the admin JSON API.
 */
final class RedirectStore
{
    public const STATUS_CODES = [301, 302, 307, 308];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(string $siteId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, locale, from_path, to_url, status_code, created_at
             FROM plugin_nexis_redirects
             WHERE site_id = :site_id
             ORDER BY from_path ASC',
        );
        $stmt->execute(['site_id' => $siteId]);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $siteId, string $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, locale, from_path, to_url, status_code, created_at
             FROM plugin_nexis_redirects
             WHERE id = :id AND site_id = :site_id
             LIMIT 1',
        );
        $stmt->execute(['id' => $id, 'site_id' => $siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByKey(string $siteId, ?string $locale, string $from): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, locale, from_path, to_url, status_code, created_at
             FROM plugin_nexis_redirects
             WHERE site_id = :site_id AND locale <=> :locale AND from_path = :from_path
             ORDER BY created_at ASC
             LIMIT 1',
        );
        $stmt->execute(['site_id' => $siteId, 'locale' => $locale, 'from_path' => $from]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function upsert(
        string $siteId,
        string $from,
        string $to,
        ?string $locale,
        int $code,
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO plugin_nexis_redirects
                (id, site_id, locale, from_path, to_url, status_code, created_at)
             VALUES (:id, :site_id, :locale, :from_path, :to_url, :status_code, :created_at)
             ON DUPLICATE KEY UPDATE
                to_url = VALUES(to_url),
                status_code = VALUES(status_code)',
        );
        $stmt->execute([
            'id' => Uuid::v7(),
            'site_id' => $siteId,
            'locale' => $locale,
            'from_path' => $from,
            'to_url' => $to,
            'status_code' => $code,
            'created_at' => gmdate('Y-m-d H:i:s.v'),
        ]);
    }

    /**
     * @throws \RuntimeException when the redirect does not exist for the site
     */
    public function update(
        string $siteId,
        string $id,
        string $from,
        string $to,
        ?string $locale,
        int $code,
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE plugin_nexis_redirects
             SET locale = :locale, from_path = :from_path, to_url = :to_url, status_code = :status_code
             WHERE id = :id AND site_id = :site_id',
        );
        $stmt->execute([
            'id' => $id,
            'site_id' => $siteId,
            'locale' => $locale,
            'from_path' => $from,
            'to_url' => $to,
            'status_code' => $code,
        ]);
        if ($stmt->rowCount() === 0) {
            // No matching row, or values unchanged: verify ownership.
            $check = $this->pdo->prepare(
                'SELECT 1 FROM plugin_nexis_redirects WHERE id = :id AND site_id = :site_id LIMIT 1',
            );
            $check->execute(['id' => $id, 'site_id' => $siteId]);
            if ($check->fetchColumn() === false) {
                throw new \RuntimeException('Redirect not found');
            }
        }
    }

    public function delete(string $siteId, string $id): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM plugin_nexis_redirects WHERE id = :id AND site_id = :site_id',
        );
        $stmt->execute(['id' => $id, 'site_id' => $siteId]);

        return $stmt->rowCount() > 0;
    }

    public function csv(string $siteId): string
    {
        $stmt = $this->pdo->prepare(
            'SELECT from_path, to_url, locale, status_code
             FROM plugin_nexis_redirects
             WHERE site_id = :site_id
             ORDER BY from_path ASC',
        );
        $stmt->execute(['site_id' => $siteId]);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return RedirectCsv::export($rows);
    }
}
