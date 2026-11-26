<?php

declare(strict_types=1);

namespace Nexis\Tests\Plugins;

use Nexis\Support\Uuid;
use PDO;
use PHPUnit\Framework\TestCase;

final class RedirectsAdminApiTest extends TestCase
{
    use PluginAdminApiHarness;

    private const BASE = '/api/v1/admin/ext/nexis/redirects';

    /** @var list<string> */
    private array $fromPaths = [];

    protected function setUp(): void
    {
        $this->bootPluginApi('plugin_nexis_redirects', 'redirects.manage', self::BASE);
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $pdo = $this->app->container->get(PDO::class);
            foreach ($this->fromPaths as $from) {
                $pdo->prepare('DELETE FROM plugin_nexis_redirects WHERE site_id = ? AND from_path = ?')
                    ->execute([$this->site->id->value, $from]);
            }
        }
        $this->fromPaths = [];
        $this->clearTokens();
    }

    public function testCreateListPatchExportAndDelete(): void
    {
        $slug = 'phpunit-' . bin2hex(random_bytes(4));
        $from = '/' . $slug;
        $this->fromPaths[] = $from;
        $this->fromPaths[] = '/' . $slug . '-moved';

        // fromPath is normalised (leading slash added).
        $created = $this->send('POST', self::BASE, ['fromPath' => $slug, 'toUrl' => '/target', 'statusCode' => 302]);
        self::assertSame(201, $created->getStatusCode(), (string) $created->getBody());
        $row = $this->decode($created)['data'];
        self::assertSame($from, $row['fromPath']);
        self::assertSame('/target', $row['toUrl']);
        self::assertSame(302, $row['statusCode']);
        self::assertNull($row['locale']);
        self::assertNotNull($row['createdAt']);
        self::assertStringEndsWith(self::BASE . '/' . $row['id'], $created->getHeaderLine('Location'));
        $id = $row['id'];

        $list = $this->send('GET', self::BASE);
        self::assertSame(200, $list->getStatusCode());
        $listed = array_values(array_filter(
            $this->decode($list)['data'],
            static fn (array $r): bool => $r['id'] === $id,
        ));
        self::assertCount(1, $listed);

        $patched = $this->send('PATCH', self::BASE . '/' . $id, [
            'toUrl' => 'https://example.com/new',
            'statusCode' => 308,
            'fromPath' => $slug . '-moved',
        ]);
        self::assertSame(200, $patched->getStatusCode(), (string) $patched->getBody());
        $data = $this->decode($patched)['data'];
        self::assertSame($from . '-moved', $data['fromPath']);
        self::assertSame('https://example.com/new', $data['toUrl']);
        self::assertSame(308, $data['statusCode']);

        // Partial update keeps the other fields.
        $partial = $this->decode($this->send('PATCH', self::BASE . '/' . $id, ['statusCode' => 301]))['data'];
        self::assertSame('https://example.com/new', $partial['toUrl']);
        self::assertSame(301, $partial['statusCode']);

        // `export` must not be swallowed by the `{id}` route.
        $export = $this->send('GET', self::BASE . '/export');
        self::assertSame(200, $export->getStatusCode());
        self::assertStringContainsString('text/csv', $export->getHeaderLine('Content-Type'));
        $csv = (string) $export->getBody();
        self::assertStringStartsWith('from_path,to_url,locale,status_code', $csv);
        self::assertStringContainsString($from . '-moved,https://example.com/new', $csv);

        self::assertSame(200, $this->send('DELETE', self::BASE . '/' . $id)->getStatusCode());
        self::assertSame(404, $this->send('DELETE', self::BASE . '/' . $id)->getStatusCode());
        self::assertSame(404, $this->send('PATCH', self::BASE . '/' . $id, ['toUrl' => '/x'])->getStatusCode());
    }

    public function testCreateWithSameKeyUpdatesTarget(): void
    {
        $from = '/phpunit-' . bin2hex(random_bytes(4));
        $this->fromPaths[] = $from;
        $locale = $this->site->defaultSiteLocale()->locale;

        $first = $this->decode($this->send('POST', self::BASE, ['fromPath' => $from, 'toUrl' => '/a', 'locale' => $locale]))['data'];
        $second = $this->send('POST', self::BASE, ['fromPath' => $from, 'toUrl' => '/b', 'locale' => $locale]);
        self::assertSame(201, $second->getStatusCode(), (string) $second->getBody());
        $row = $this->decode($second)['data'];
        self::assertSame($first['id'], $row['id']);
        self::assertSame('/b', $row['toUrl']);
        self::assertSame($locale, $row['locale']);
    }

    public function testValidation(): void
    {
        foreach ([
            [],
            ['fromPath' => '/a'],
            ['toUrl' => '/a'],
            ['fromPath' => '/', 'toUrl' => '/a'],
            ['fromPath' => '/a', 'toUrl' => 'javascript:alert(1)'],
            ['fromPath' => '/a', 'toUrl' => '/b', 'statusCode' => 303],
            ['fromPath' => '/a', 'toUrl' => '/b', 'statusCode' => '301'],
            ['fromPath' => '/a', 'toUrl' => '/b', 'locale' => 5],
            ['fromPath' => '/a', 'toUrl' => '/b', 'bogus' => 1],
        ] as $body) {
            $response = $this->send('POST', self::BASE, $body);
            self::assertSame(422, $response->getStatusCode(), json_encode($body, JSON_THROW_ON_ERROR));
        }
    }

    public function testNeedsRedirectsManageScope(): void
    {
        $this->token = $this->tokenWithScopes(['content.page.edit']);

        foreach ([
            ['GET', self::BASE, null],
            ['POST', self::BASE, ['fromPath' => '/a', 'toUrl' => '/b']],
            ['GET', self::BASE . '/export', null],
            ['PATCH', self::BASE . '/' . Uuid::v7(), ['toUrl' => '/b']],
            ['DELETE', self::BASE . '/' . Uuid::v7(), null],
        ] as [$method, $path, $body]) {
            $response = $this->send($method, $path, $body);
            self::assertSame(403, $response->getStatusCode(), $method . ' ' . $path);
            self::assertSame(
                ['redirects.manage'],
                $this->decode($response)['error']['details']['requiredPermissions'] ?? null,
            );
        }
    }
}
