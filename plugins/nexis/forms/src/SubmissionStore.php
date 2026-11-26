<?php

declare(strict_types=1);

namespace Nexis\Plugins\Forms;

use PDO;

/**
 * Thin DB access for form submissions, shared by the HTML admin and the admin JSON API.
 */
final class SubmissionStore
{
    private const COLUMNS = 'id, form_id, locale, name, email, message, payload_json, created_at, read_at';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(string $siteId, string $locale, string $status, string $q, int $limit): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM plugin_nexis_forms_submissions WHERE site_id = :site_id';
        $params = ['site_id' => $siteId];
        if ($locale !== '') {
            $sql .= ' AND locale = :locale';
            $params['locale'] = $locale;
        }
        if ($status === 'unread') {
            $sql .= ' AND read_at IS NULL';
        } elseif ($status === 'read') {
            $sql .= ' AND read_at IS NOT NULL';
        }
        if ($q !== '') {
            $sql .= ' AND (name LIKE :q1 OR email LIKE :q2 OR message LIKE :q3 OR payload_json LIKE :q4)';
            foreach (['q1', 'q2', 'q3', 'q4'] as $key) {
                $params[$key] = '%' . $q . '%';
            }
        }
        $sql .= ' ORDER BY created_at DESC LIMIT ' . max(1, $limit);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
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
            'SELECT ' . self::COLUMNS . ' FROM plugin_nexis_forms_submissions
             WHERE id = :id AND site_id = :site_id
             LIMIT 1',
        );
        $stmt->execute(['id' => $id, 'site_id' => $siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function setRead(string $siteId, string $id, bool $read): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE plugin_nexis_forms_submissions
             SET read_at = :read_at
             WHERE id = :id AND site_id = :site_id',
        );
        $stmt->execute([
            'read_at' => $read ? gmdate('Y-m-d H:i:s.v') : null,
            'id' => $id,
            'site_id' => $siteId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function delete(string $siteId, string $id): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM plugin_nexis_forms_submissions WHERE id = :id AND site_id = :site_id',
        );
        $stmt->execute(['id' => $id, 'site_id' => $siteId]);

        return $stmt->rowCount() > 0;
    }

    public function csv(string $siteId): string
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . '
             FROM plugin_nexis_forms_submissions
             WHERE site_id = :site_id
             ORDER BY created_at ASC',
        );
        $stmt->execute(['site_id' => $siteId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return '';
        }
        fputcsv($fh, ['id', 'form_id', 'locale', 'name', 'email', 'message', 'payload_json', 'created_at', 'read_at'], ',', '"', '');
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            fputcsv($fh, [
                (string) ($row['id'] ?? ''),
                (string) ($row['form_id'] ?? ''),
                (string) ($row['locale'] ?? ''),
                (string) ($row['name'] ?? ''),
                (string) ($row['email'] ?? ''),
                (string) ($row['message'] ?? ''),
                (string) ($row['payload_json'] ?? ''),
                (string) ($row['created_at'] ?? ''),
                (string) ($row['read_at'] ?? ''),
            ], ',', '"', '');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return is_string($csv) ? $csv : '';
    }
}
