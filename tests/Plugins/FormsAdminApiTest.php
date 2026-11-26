<?php

declare(strict_types=1);

namespace Nexis\Tests\Plugins;

use Nexis\Api\ApiError;
use Nexis\Support\Uuid;
use PDO;
use PHPUnit\Framework\TestCase;

final class FormsAdminApiTest extends TestCase
{
    use PluginAdminApiHarness;

    private const BASE = '/api/v1/admin/ext/nexis/forms/submissions';

    /** @var list<string> */
    private array $submissionIds = [];

    protected function setUp(): void
    {
        $this->bootPluginApi('plugin_nexis_forms_submissions', 'forms.manage', self::BASE . '?limit=1');
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $pdo = $this->app->container->get(PDO::class);
            foreach ($this->submissionIds as $id) {
                $pdo->prepare('DELETE FROM plugin_nexis_forms_submissions WHERE id = ?')->execute([$id]);
            }
        }
        $this->submissionIds = [];
        $this->clearTokens();
    }

    public function testListShowPatchExportAndDelete(): void
    {
        $marker = 'phpunit-' . bin2hex(random_bytes(4));
        $id = $this->insertSubmission($marker, ['topic' => 'api', 'n' => 3]);

        $list = $this->send('GET', self::BASE . '?q=' . $marker . '&status=unread&limit=5');
        self::assertSame(200, $list->getStatusCode(), (string) $list->getBody());
        $payload = $this->decode($list);
        self::assertCount(1, $payload['data']);
        $row = $payload['data'][0];
        self::assertSame($id, $row['id']);
        self::assertSame($marker, $row['name']);
        self::assertSame(['topic' => 'api', 'n' => 3], $row['payload']);
        self::assertNull($row['readAt']);
        self::assertNotNull($row['createdAt']);
        self::assertArrayHasKey('formId', $row);
        self::assertSame(5, $payload['meta']['limit'] ?? null);
        self::assertSame(1, $payload['meta']['count'] ?? null);

        self::assertSame(422, $this->send('GET', self::BASE . '?status=bogus')->getStatusCode());

        $shown = $this->send('GET', self::BASE . '/' . $id);
        self::assertSame(200, $shown->getStatusCode());
        self::assertSame($id, $this->decode($shown)['data']['id']);

        $read = $this->send('PATCH', self::BASE . '/' . $id, ['read' => true]);
        self::assertSame(200, $read->getStatusCode(), (string) $read->getBody());
        self::assertNotNull($this->decode($read)['data']['readAt']);

        $unread = $this->send('GET', self::BASE . '?q=' . $marker . '&status=unread');
        self::assertCount(0, $this->decode($unread)['data']);

        $back = $this->send('PATCH', self::BASE . '/' . $id, ['read' => false]);
        self::assertNull($this->decode($back)['data']['readAt']);

        self::assertSame(422, $this->send('PATCH', self::BASE . '/' . $id, ['read' => 'yes'])->getStatusCode());
        self::assertSame(422, $this->send('PATCH', self::BASE . '/' . $id, ['name' => 'x'])->getStatusCode());

        // `export` must not be swallowed by the `{id}` route.
        $export = $this->send('GET', self::BASE . '/export');
        self::assertSame(200, $export->getStatusCode());
        self::assertStringContainsString('text/csv', $export->getHeaderLine('Content-Type'));
        self::assertStringContainsString('attachment', $export->getHeaderLine('Content-Disposition'));
        $csv = (string) $export->getBody();
        self::assertStringStartsWith('id,form_id,locale,name,email,message,payload_json,created_at,read_at', $csv);
        self::assertStringContainsString($id, $csv);

        $deleted = $this->send('DELETE', self::BASE . '/' . $id);
        self::assertSame(200, $deleted->getStatusCode(), (string) $deleted->getBody());
        self::assertSame(404, $this->send('GET', self::BASE . '/' . $id)->getStatusCode());
        self::assertSame(404, $this->send('DELETE', self::BASE . '/' . $id)->getStatusCode());
        self::assertSame(
            ApiError::NOT_FOUND,
            $this->decode($this->send('PATCH', self::BASE . '/' . $id, ['read' => true]))['error']['code'] ?? null,
        );
    }

    public function testNeedsFormsManageScope(): void
    {
        $this->token = $this->tokenWithScopes(['content.page.edit']);

        foreach ([['GET', self::BASE], ['GET', self::BASE . '/export'], ['DELETE', self::BASE . '/' . Uuid::v7()]] as [$method, $path]) {
            $response = $this->send($method, $path);
            self::assertSame(403, $response->getStatusCode(), $method . ' ' . $path);
            self::assertSame(
                ['forms.manage'],
                $this->decode($response)['error']['details']['requiredPermissions'] ?? null,
            );
        }
    }

    public function testRequiresAuthentication(): void
    {
        $this->token = 'nx_invalid';
        self::assertSame(401, $this->send('GET', self::BASE)->getStatusCode());
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function insertSubmission(string $name, array $payload): string
    {
        $id = Uuid::v7();
        $this->app->container->get(PDO::class)->prepare(
            'INSERT INTO plugin_nexis_forms_submissions
                (id, site_id, locale, name, email, message, payload_json, created_at)
             VALUES (:id, :site_id, :locale, :name, :email, :message, :payload, :created_at)',
        )->execute([
            'id' => $id,
            'site_id' => $this->site->id->value,
            'locale' => $this->site->defaultSiteLocale()->locale,
            'name' => $name,
            'email' => 'phpunit@example.test',
            'message' => 'PHPUnit message',
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_at' => gmdate('Y-m-d H:i:s.v'),
        ]);
        $this->submissionIds[] = $id;

        return $id;
    }
}
