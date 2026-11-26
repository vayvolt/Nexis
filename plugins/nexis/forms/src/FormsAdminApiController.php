<?php

declare(strict_types=1);

namespace Nexis\Plugins\Forms;

use DateTimeImmutable;
use DateTimeZone;
use Nexis\Api\ApiGuard;
use Nexis\Api\ApiSerializer;
use Nexis\Http\RequestInput;
use Nexis\Http\ResponseFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Admin JSON API for form submissions (`/api/v1/admin/ext/nexis/forms/submissions`).
 */
final class FormsAdminApiController
{
    public const PERMISSION = 'forms.manage';

    private const MAX_LIMIT = 200;

    public function __construct(
        private ApiGuard $guard,
        private SubmissionStore $store,
        private ResponseFactory $responses,
    ) {
    }

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $ctx = $this->authorize($request);
        if ($ctx instanceof ResponseInterface) {
            return $ctx;
        }

        $status = RequestInput::query($request, 'status', 'all');
        if (!in_array($status, ['all', 'unread', 'read'], true)) {
            return $this->guard->invalid($request, 'api.error.invalid_request', ['invalidFields' => ['status']]);
        }
        $limit = (int) RequestInput::query($request, 'limit', (string) self::MAX_LIMIT);
        $limit = $limit < 1 ? self::MAX_LIMIT : min(self::MAX_LIMIT, $limit);

        $rows = $this->store->list(
            $ctx,
            trim(RequestInput::query($request, 'locale')),
            $status,
            trim(RequestInput::query($request, 'q')),
            $limit,
        );

        return $this->guard->okList(
            $request,
            array_map(self::present(...), $rows),
            ['count' => count($rows), 'limit' => $limit],
        );
    }

    public function show(ServerRequestInterface $request): ResponseInterface
    {
        $ctx = $this->authorize($request);
        if ($ctx instanceof ResponseInterface) {
            return $ctx;
        }
        $row = $this->store->find($ctx, (string) $request->getAttribute('id', ''));
        if ($row === null) {
            return $this->guard->notFound($request);
        }

        return $this->guard->ok($request, self::present($row));
    }

    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $ctx = $this->authorize($request);
        if ($ctx instanceof ResponseInterface) {
            return $ctx;
        }
        $id = (string) $request->getAttribute('id', '');
        $current = $this->store->find($ctx, $id);
        if ($current === null) {
            return $this->guard->notFound($request);
        }

        $body = $this->guard->json($request);
        if ($body instanceof ResponseInterface) {
            return $body;
        }
        $unknown = array_values(array_diff(array_keys($body), ['read']));
        if ($unknown !== []) {
            return $this->guard->invalid($request, 'api.error.unknown_fields', [
                'unknownFields' => $unknown,
                'allowedFields' => ['read'],
            ]);
        }
        if (!array_key_exists('read', $body) || !is_bool($body['read'])) {
            return $this->guard->invalid($request, 'api.error.field_type', ['invalidFields' => ['read']]);
        }

        $isRead = ($current['read_at'] ?? null) !== null;
        if ($isRead !== $body['read']) {
            $this->store->setRead($ctx, $id, $body['read']);
        }
        $row = $this->store->find($ctx, $id) ?? $current;

        return $this->guard->ok($request, self::present($row));
    }

    public function delete(ServerRequestInterface $request): ResponseInterface
    {
        $ctx = $this->authorize($request);
        if ($ctx instanceof ResponseInterface) {
            return $ctx;
        }
        $id = (string) $request->getAttribute('id', '');
        if (!$this->store->delete($ctx, $id)) {
            return $this->guard->notFound($request);
        }

        return $this->guard->ok($request, ['id' => $id, 'deleted' => true]);
    }

    public function export(ServerRequestInterface $request): ResponseInterface
    {
        $ctx = $this->authorize($request);
        if ($ctx instanceof ResponseInterface) {
            return $ctx;
        }

        return $this->responses->text($this->store->csv($ctx), 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="forms-export-' . gmdate('Ymd-His') . '.csv"')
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
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        $rawPayload = $row['payload_json'] ?? null;
        $payload = null;
        if (is_string($rawPayload) && $rawPayload !== '') {
            $decoded = json_decode($rawPayload, true);
            $payload = json_last_error() === JSON_ERROR_NONE && (is_array($decoded)) ? $decoded : $rawPayload;
            if (is_array($payload) && $payload === []) {
                $payload = new \stdClass();
            }
        }

        return [
            'id' => (string) ($row['id'] ?? ''),
            'formId' => isset($row['form_id']) ? (string) $row['form_id'] : null,
            'locale' => (string) ($row['locale'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'message' => (string) ($row['message'] ?? ''),
            'payload' => $payload,
            'createdAt' => self::date($row['created_at'] ?? null),
            'readAt' => self::date($row['read_at'] ?? null),
        ];
    }

    private static function date(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            return ApiSerializer::date(new DateTimeImmutable($value, new DateTimeZone('UTC')));
        } catch (\Throwable) {
            return null;
        }
    }
}
