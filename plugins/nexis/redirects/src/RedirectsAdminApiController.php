<?php

declare(strict_types=1);

namespace Nexis\Plugins\Redirects;

use DateTimeImmutable;
use DateTimeZone;
use Nexis\Api\ApiGuard;
use Nexis\Api\ApiSerializer;
use Nexis\Http\ResponseFactory;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Admin JSON API for redirects (`/api/v1/admin/ext/nexis/redirects`).
 */
final class RedirectsAdminApiController
{
    public const PERMISSION = 'redirects.manage';

    private const FIELDS = ['fromPath', 'toUrl', 'locale', 'statusCode'];
    private const MAX_URL_LENGTH = 500;
    private const MAX_LOCALE_LENGTH = 16;

    public function __construct(
        private ApiGuard $guard,
        private RedirectStore $store,
        private ResponseFactory $responses,
    ) {
    }

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $siteId = $this->authorize($request);
        if ($siteId instanceof ResponseInterface) {
            return $siteId;
        }
        $rows = $this->store->list($siteId);

        return $this->guard->okList($request, array_map(self::present(...), $rows), ['count' => count($rows)]);
    }

    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $siteId = $this->authorize($request);
        if ($siteId instanceof ResponseInterface) {
            return $siteId;
        }
        $body = $this->body($request);
        if ($body instanceof ResponseInterface) {
            return $body;
        }
        if (!isset($body['fromPath'], $body['toUrl'])) {
            return $this->guard->invalid($request, 'api.error.invalid_request', [
                'invalidFields' => array_values(array_filter(
                    ['fromPath', 'toUrl'],
                    static fn (string $f): bool => !isset($body[$f]),
                )),
            ]);
        }
        $values = $this->values($request, $body, ['from' => '', 'to' => '', 'locale' => null, 'code' => 301]);
        if ($values instanceof ResponseInterface) {
            return $values;
        }

        try {
            $this->store->upsert($siteId, $values['from'], $values['to'], $values['locale'], $values['code']);
        } catch (\Throwable) {
            return $this->guard->invalid($request, 'api.error.invalid_request');
        }
        $row = $this->store->findByKey($siteId, $values['locale'], $values['from']);
        if ($row === null) {
            return $this->guard->invalid($request, 'api.error.invalid_request');
        }

        return $this->guard->created(
            $request,
            self::present($row),
            (string) $request->getAttribute('base_path', '') . '/api/v1/admin/ext/nexis/redirects/' . $row['id'],
        );
    }

    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $siteId = $this->authorize($request);
        if ($siteId instanceof ResponseInterface) {
            return $siteId;
        }
        $id = (string) $request->getAttribute('id', '');
        $current = $this->store->find($siteId, $id);
        if ($current === null) {
            return $this->guard->notFound($request);
        }
        $body = $this->body($request);
        if ($body instanceof ResponseInterface) {
            return $body;
        }
        $values = $this->values($request, $body, [
            'from' => (string) $current['from_path'],
            'to' => (string) $current['to_url'],
            'locale' => is_string($current['locale'] ?? null) ? $current['locale'] : null,
            'code' => (int) $current['status_code'],
        ]);
        if ($values instanceof ResponseInterface) {
            return $values;
        }

        try {
            $this->store->update($siteId, $id, $values['from'], $values['to'], $values['locale'], $values['code']);
        } catch (PDOException) {
            return $this->guard->invalid($request, 'api.error.invalid_request', ['conflict' => ['fromPath', 'locale']]);
        } catch (\RuntimeException) {
            return $this->guard->notFound($request);
        }
        $row = $this->store->find($siteId, $id);

        return $row === null ? $this->guard->notFound($request) : $this->guard->ok($request, self::present($row));
    }

    public function delete(ServerRequestInterface $request): ResponseInterface
    {
        $siteId = $this->authorize($request);
        if ($siteId instanceof ResponseInterface) {
            return $siteId;
        }
        $id = (string) $request->getAttribute('id', '');
        if (!$this->store->delete($siteId, $id)) {
            return $this->guard->notFound($request);
        }

        return $this->guard->ok($request, ['id' => $id, 'deleted' => true]);
    }

    public function export(ServerRequestInterface $request): ResponseInterface
    {
        $siteId = $this->authorize($request);
        if ($siteId instanceof ResponseInterface) {
            return $siteId;
        }

        return $this->responses->text($this->store->csv($siteId), 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="redirects.csv"')
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * @return string|ResponseInterface Site id, or the error envelope
     */
    private function authorize(ServerRequestInterface $request): string|ResponseInterface
    {
        $ctx = $this->guard->context($request);
        if ($ctx instanceof ResponseInterface) {
            return $ctx;
        }
        [, $site] = $ctx;
        $denied = $this->guard->assertApiPermission($request, $site, self::PERMISSION);
        if ($denied !== null) {
            return $denied;
        }

        return $site->id->value;
    }

    /**
     * @return array<string, mixed>|ResponseInterface
     */
    private function body(ServerRequestInterface $request): array|ResponseInterface
    {
        $body = $this->guard->json($request);
        if ($body instanceof ResponseInterface) {
            return $body;
        }
        $unknown = array_values(array_diff(array_keys($body), self::FIELDS));
        if ($unknown !== []) {
            return $this->guard->invalid($request, 'api.error.unknown_fields', [
                'unknownFields' => $unknown,
                'allowedFields' => self::FIELDS,
            ]);
        }

        return $body;
    }

    /**
     * Applies the sent fields over $base (PATCH semantics; create passes defaults).
     *
     * @param array<string, mixed> $body
     * @param array{from: string, to: string, locale: ?string, code: int} $base
     * @return array{from: string, to: string, locale: ?string, code: int}|ResponseInterface
     */
    private function values(ServerRequestInterface $request, array $body, array $base): array|ResponseInterface
    {
        $invalid = [];
        $out = $base;

        if (array_key_exists('fromPath', $body)) {
            $from = is_string($body['fromPath']) ? RedirectCsv::normalizeFrom($body['fromPath']) : '';
            if ($from === '' || strlen($from) > self::MAX_URL_LENGTH) {
                $invalid[] = 'fromPath';
            }
            $out['from'] = $from;
        }
        if (array_key_exists('toUrl', $body)) {
            $to = is_string($body['toUrl']) ? trim($body['toUrl']) : '';
            if ($to === ''
                || strlen($to) > self::MAX_URL_LENGTH
                || preg_match('#^(/|https?://)#i', $to) !== 1
            ) {
                $invalid[] = 'toUrl';
            }
            $out['to'] = $to;
        }
        if (array_key_exists('locale', $body)) {
            $locale = $body['locale'];
            if ($locale === null || $locale === '') {
                $out['locale'] = null;
            } elseif (is_string($locale) && strlen(trim($locale)) <= self::MAX_LOCALE_LENGTH) {
                $out['locale'] = trim($locale);
            } else {
                $invalid[] = 'locale';
            }
        }
        if (array_key_exists('statusCode', $body)) {
            $code = $body['statusCode'];
            if (is_int($code) && in_array($code, RedirectStore::STATUS_CODES, true)) {
                $out['code'] = $code;
            } else {
                $invalid[] = 'statusCode';
            }
        }

        if ($invalid !== []) {
            return $this->guard->invalid($request, 'api.error.invalid_request', ['invalidFields' => $invalid]);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        $createdAt = null;
        if (is_string($row['created_at'] ?? null) && $row['created_at'] !== '') {
            try {
                $createdAt = ApiSerializer::date(new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC')));
            } catch (\Throwable) {
                $createdAt = null;
            }
        }

        return [
            'id' => (string) ($row['id'] ?? ''),
            'fromPath' => (string) ($row['from_path'] ?? ''),
            'toUrl' => (string) ($row['to_url'] ?? ''),
            'locale' => is_string($row['locale'] ?? null) && $row['locale'] !== '' ? $row['locale'] : null,
            'statusCode' => (int) ($row['status_code'] ?? 301),
            'createdAt' => $createdAt,
        ];
    }
}
