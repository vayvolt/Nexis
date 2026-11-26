<?php

declare(strict_types=1);

namespace Nexis\Tests\Api;

use Nexis\Api\ApiError;
use Nexis\Api\ApiTokenStore;
use Nexis\Auth\Permission;
use Nexis\Auth\SitePolicy;
use Nexis\Auth\User;
use Nexis\Auth\UserRepository;
use Nexis\Kernel\Application;
use Nexis\Site\Site;
use Nexis\Site\SiteRepository;
use Nexis\Tests\Support\BootsApplication;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * P1 admin endpoints (review workflow, scheduling, trash, media, menus)
 * end-to-end through routing and Bearer tokens.
 */
final class AdminP1ApiTest extends TestCase
{
    use BootsApplication;

    private Application $app;
    private Site $site;
    private User $editor;
    private string $token;

    /** @var list<string> */
    private array $pageIds = [];

    /** @var list<string> */
    private array $mediaIds = [];

    /** @var list<string> */
    private array $folderIds = [];

    /** @var list<string> */
    private array $tokenIds = [];

    protected function setUp(): void
    {
        $this->app = $this->bootApp();
        $site = $this->app->container->get(SiteRepository::class)->installed();
        if ($site === null) {
            self::markTestSkipped('No site installed.');
        }
        $this->site = $site;

        $editor = $this->memberWithAllP1Rights($site);
        if ($editor === null) {
            self::markTestSkipped('No member with page edit/publish, media and menu rights.');
        }
        $this->editor = $editor;
        $this->token = $this->tokenWithScopes([
            Permission::CONTENT_PAGE_EDIT,
            Permission::CONTENT_PAGE_PUBLISH,
            Permission::CONTENT_MEDIA_MANAGE,
            Permission::CONTENT_MENU_MANAGE,
        ]);
    }

    protected function tearDown(): void
    {
        $pdo = $this->app->container->get(PDO::class);
        foreach ($this->pageIds as $pageId) {
            $pdo->prepare('DELETE FROM pages WHERE id = ?')->execute([$pageId]);
        }
        foreach ($this->mediaIds as $mediaId) {
            $pdo->prepare('DELETE FROM media_variants WHERE asset_id = ?')->execute([$mediaId]);
            $pdo->prepare('DELETE FROM media_assets WHERE id = ?')->execute([$mediaId]);
        }
        foreach ($this->folderIds as $folderId) {
            $pdo->prepare('DELETE FROM media_folders WHERE id = ?')->execute([$folderId]);
        }
        foreach ($this->tokenIds as $tokenId) {
            $pdo->prepare('DELETE FROM api_tokens WHERE id = ?')->execute([$tokenId]);
        }
        $this->pageIds = [];
        $this->mediaIds = [];
        $this->folderIds = [];
        $this->tokenIds = [];
    }

    public function testSubmitReviewThenRejectReview(): void
    {
        $page = $this->createPage('P1 Review');
        self::assertSame('draft', $page['status']);

        $submitted = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/submit-review', []);
        self::assertSame(200, $submitted->getStatusCode(), (string) $submitted->getBody());
        self::assertSame('in_review', $this->decode($submitted)['data']['status']);

        // Idempotent: a page in review stays in review.
        $again = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/submit-review', []);
        self::assertSame(200, $again->getStatusCode());
        self::assertSame('in_review', $this->decode($again)['data']['status']);

        $rejected = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/reject-review', []);
        self::assertSame(200, $rejected->getStatusCode(), (string) $rejected->getBody());
        self::assertSame('draft', $this->decode($rejected)['data']['status']);
    }

    public function testReviewEndpointsNeedTheRightScopes(): void
    {
        $page = $this->createPage('P1 Review Scope');
        $this->token = $this->tokenWithScopes([Permission::CONTENT_PAGE_EDIT]);

        foreach (['submit-review', 'reject-review', 'schedule', 'schedule-unpublish'] as $action) {
            $response = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/' . $action, []);
            self::assertSame(403, $response->getStatusCode(), $action);
            self::assertSame(ApiError::FORBIDDEN, $this->decode($response)['error']['code'] ?? null, $action);
        }
        self::assertSame(
            [Permission::CONTENT_PAGE_SUBMIT_REVIEW, Permission::CONTENT_PAGE_PUBLISH],
            $this->decode($this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/submit-review', []))['error']['details']['requiredPermissions'] ?? null,
        );

        $this->token = $this->tokenWithScopes([Permission::CONTENT_PAGE_PUBLISH]);
        foreach ([
            ['GET', '/api/v1/admin/pages/trash'],
            ['POST', '/api/v1/admin/pages/trash/empty'],
            ['POST', '/api/v1/admin/pages/' . $page['id'] . '/restore'],
            ['POST', '/api/v1/admin/pages/' . $page['id'] . '/purge'],
            ['DELETE', '/api/v1/admin/pages/' . $page['id']],
        ] as [$method, $path]) {
            $response = $this->send($method, $path, $method === 'GET' ? null : []);
            self::assertSame(403, $response->getStatusCode(), $method . ' ' . $path);
            self::assertSame(
                [Permission::CONTENT_PAGE_EDIT],
                $this->decode($response)['error']['details']['requiredPermissions'] ?? null,
            );
        }
    }

    public function testScheduleAndScheduleUnpublish(): void
    {
        $page = $this->createPage('P1 Schedule');

        $invalid = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/schedule', ['scheduledAt' => 'not a date']);
        self::assertSame(422, $invalid->getStatusCode());
        $missing = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/schedule', []);
        self::assertSame(422, $missing->getStatusCode());
        $unknown = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/schedule', ['at' => '2031-01-01T10:00']);
        self::assertSame(422, $unknown->getStatusCode());
        self::assertSame(['at'], $this->decode($unknown)['error']['details']['unknownFields'] ?? null);

        $scheduled = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/schedule', ['scheduledAt' => '2031-01-01T10:00']);
        self::assertSame(200, $scheduled->getStatusCode(), (string) $scheduled->getBody());
        $data = $this->decode($scheduled)['data'];
        self::assertSame('scheduled', $data['status']);
        self::assertNotNull($data['scheduledAt']);

        // Not live yet: planning an unpublish makes no sense.
        $notLive = $this->send('POST', '/api/v1/admin/pages/' . $page['id'] . '/schedule-unpublish', [
            'unpublishAt' => '2031-02-01T10:00',
        ]);
        self::assertSame(422, $notLive->getStatusCode());
        self::assertSame(ApiError::INVALID_REQUEST, $this->decode($notLive)['error']['code'] ?? null);
    }

    public function testSoftDeleteRestoreAndPurge(): void
    {
        $page = $this->createPage('P1 Papierkorb');
        $id = (string) $page['id'];

        $deleted = $this->send('DELETE', '/api/v1/admin/pages/' . $id);
        self::assertSame(200, $deleted->getStatusCode(), (string) $deleted->getBody());
        self::assertGreaterThanOrEqual(1, $this->decode($deleted)['data']['deleted']);

        $gone = $this->send('GET', '/api/v1/admin/pages/' . $id);
        self::assertSame(404, $gone->getStatusCode());
        $twice = $this->send('DELETE', '/api/v1/admin/pages/' . $id);
        self::assertSame(404, $twice->getStatusCode());

        // The static trash route must win over GET /pages/{id}.
        $trash = $this->send('GET', '/api/v1/admin/pages/trash');
        self::assertSame(200, $trash->getStatusCode(), (string) $trash->getBody());
        $groups = $this->decode($trash)['data'];
        self::assertContains($id, array_column($groups, 'id'));
        $group = array_values(array_filter($groups, static fn (array $row): bool => $row['id'] === $id))[0];
        self::assertSame('P1 Papierkorb', $group['title']);
        self::assertSame($page['path'], $group['path']);
        self::assertNotNull($group['deletedAt']);

        $restored = $this->send('POST', '/api/v1/admin/pages/' . $id . '/restore', []);
        self::assertSame(200, $restored->getStatusCode(), (string) $restored->getBody());
        $restoredData = $this->decode($restored)['data'];
        self::assertGreaterThanOrEqual(1, $restoredData['restored']);
        self::assertSame($id, $restoredData['page']['id']);
        self::assertSame(200, $this->send('GET', '/api/v1/admin/pages/' . $id)->getStatusCode());

        // Restoring something that is not in the trash is a 404.
        $notTrashed = $this->send('POST', '/api/v1/admin/pages/' . $id . '/restore', []);
        self::assertSame(404, $notTrashed->getStatusCode());
        self::assertSame('page.not_found', $this->decode($notTrashed)['error']['code'] ?? null);

        self::assertSame(200, $this->send('DELETE', '/api/v1/admin/pages/' . $id)->getStatusCode());
        $purged = $this->send('POST', '/api/v1/admin/pages/' . $id . '/purge', []);
        self::assertSame(200, $purged->getStatusCode(), (string) $purged->getBody());
        self::assertGreaterThanOrEqual(1, $this->decode($purged)['data']['purged']);

        $afterPurge = $this->send('GET', '/api/v1/admin/pages/trash');
        self::assertNotContains($id, array_column($this->decode($afterPurge)['data'], 'id'));
        self::assertSame(404, $this->send('POST', '/api/v1/admin/pages/' . $id . '/purge', [])->getStatusCode());
    }

    public function testMediaShowUpdateAndDelete(): void
    {
        $created = $this->upload($this->tinyPng(), ['alt_text' => 'P1 pixel']);
        self::assertSame(201, $created->getStatusCode(), (string) $created->getBody());
        $media = $this->decode($created)['data'];
        $id = (string) $media['id'];
        $this->mediaIds[] = $id;

        $shown = $this->send('GET', '/api/v1/admin/media/' . $id);
        self::assertSame(200, $shown->getStatusCode(), (string) $shown->getBody());
        self::assertSame($id, $this->decode($shown)['data']['id']);
        self::assertSame('P1 pixel', $this->decode($shown)['data']['altText']);

        self::assertSame(404, $this->send('GET', '/api/v1/admin/media/not-a-uuid')->getStatusCode());

        $folder = $this->send('POST', '/api/v1/admin/media/folders', ['name' => 'P1 Ordner']);
        self::assertSame(201, $folder->getStatusCode(), (string) $folder->getBody());
        $folderId = (string) $this->decode($folder)['data']['id'];
        $this->folderIds[] = $folderId;

        // The static folders route must win over GET /media/{id}.
        $folders = $this->send('GET', '/api/v1/admin/media/folders');
        self::assertSame(200, $folders->getStatusCode(), (string) $folders->getBody());
        self::assertContains($folderId, array_column($this->decode($folders)['data'], 'id'));

        $blank = $this->send('POST', '/api/v1/admin/media/folders', ['name' => '  ']);
        self::assertSame(422, $blank->getStatusCode());

        $updated = $this->send('PATCH', '/api/v1/admin/media/' . $id, [
            'altText' => 'P1 pixel v2',
            'focusX' => 25,
            'focusY' => 75.5,
            'folderId' => $folderId,
        ]);
        self::assertSame(200, $updated->getStatusCode(), (string) $updated->getBody());
        $data = $this->decode($updated)['data'];
        self::assertSame('P1 pixel v2', $data['altText']);
        self::assertSame(25.0, (float) $data['focus']['x']);
        self::assertSame(75.5, (float) $data['focus']['y']);
        self::assertSame($folderId, $data['folderId']);

        $unfiled = $this->send('PATCH', '/api/v1/admin/media/' . $id, ['folderId' => null]);
        self::assertSame(200, $unfiled->getStatusCode(), (string) $unfiled->getBody());
        self::assertNull($this->decode($unfiled)['data']['folderId']);
        self::assertSame('P1 pixel v2', $this->decode($unfiled)['data']['altText']);

        self::assertSame(422, $this->send('PATCH', '/api/v1/admin/media/' . $id, ['altText' => ''])->getStatusCode());
        self::assertSame(422, $this->send('PATCH', '/api/v1/admin/media/' . $id, ['focusX' => 500])->getStatusCode());
        self::assertSame(422, $this->send('PATCH', '/api/v1/admin/media/' . $id, ['folderId' => \Nexis\Support\Uuid::v7()])->getStatusCode());
        self::assertSame(422, $this->send('PATCH', '/api/v1/admin/media/' . $id, ['nope' => 1])->getStatusCode());

        $deletedFolder = $this->send('DELETE', '/api/v1/admin/media/folders/' . $folderId);
        self::assertSame(200, $deletedFolder->getStatusCode(), (string) $deletedFolder->getBody());
        self::assertSame(404, $this->send('DELETE', '/api/v1/admin/media/folders/' . $folderId)->getStatusCode());

        $deleted = $this->send('DELETE', '/api/v1/admin/media/' . $id);
        self::assertSame(200, $deleted->getStatusCode(), (string) $deleted->getBody());
        self::assertSame(404, $this->send('GET', '/api/v1/admin/media/' . $id)->getStatusCode());
    }

    public function testDomainEventsFireForMediaDeleteAndPageUpdate(): void
    {
        $events = $this->app->container->get(\Nexis\Event\EventDispatcher::class);
        $deleted = [];
        $updated = [];
        $events->listen(\Nexis\Event\MediaDeleted::class, static function (\Nexis\Event\MediaDeleted $e) use (&$deleted): void {
            $deleted[] = $e;
        });
        $events->listen(\Nexis\Event\PageUpdated::class, static function (\Nexis\Event\PageUpdated $e) use (&$updated): void {
            $updated[] = $e;
        });

        $media = $this->decode($this->upload($this->tinyPng(), ['alt_text' => 'Event pixel']))['data'];
        $mediaId = (string) $media['id'];
        $this->mediaIds[] = $mediaId;
        self::assertSame(200, $this->send('DELETE', '/api/v1/admin/media/' . $mediaId)->getStatusCode());
        self::assertCount(1, $deleted);
        self::assertSame($mediaId, $deleted[0]->mediaId->value);
        self::assertSame('image/png', $deleted[0]->mime);
        self::assertSame('pixel.png', $deleted[0]->originalName);

        $page = $this->createPage('P1 Updated Event');
        $patched = $this->send('PATCH', '/api/v1/admin/pages/' . $page['id'], ['title' => 'P1 Updated Event v2']);
        self::assertSame(200, $patched->getStatusCode(), (string) $patched->getBody());
        self::assertCount(1, $updated);
        self::assertSame($page['id'], $updated[0]->pageId->value);
        self::assertSame('P1 Updated Event v2', $updated[0]->title);
        self::assertSame($this->editor->id->value, $updated[0]->actorId->value);
    }

    public function testMediaEndpointsNeedTheMediaScope(): void
    {
        $this->token = $this->tokenWithScopes([Permission::CONTENT_PAGE_EDIT]);

        foreach ([
            ['GET', '/api/v1/admin/media/folders'],
            ['POST', '/api/v1/admin/media/folders'],
            ['GET', '/api/v1/admin/media/' . \Nexis\Support\Uuid::v7()],
            ['PATCH', '/api/v1/admin/media/' . \Nexis\Support\Uuid::v7()],
            ['DELETE', '/api/v1/admin/media/' . \Nexis\Support\Uuid::v7()],
        ] as [$method, $path]) {
            $response = $this->send($method, $path, in_array($method, ['GET', 'DELETE'], true) ? null : []);
            self::assertSame(403, $response->getStatusCode(), $method . ' ' . $path);
            self::assertSame(
                [Permission::CONTENT_MEDIA_MANAGE],
                $this->decode($response)['error']['details']['requiredPermissions'] ?? null,
            );
        }
    }

    public function testRevisionsListAndParentIdPatch(): void
    {
        $parent = $this->createPage('P1 Parent');
        $child = $this->createPage('P1 Child');

        $current = $this->send('GET', '/api/v1/admin/pages/' . $child['id'] . '/document');
        self::assertSame(200, $current->getStatusCode(), (string) $current->getBody());
        $hash = $this->decode($current)['data']['documentHash'] ?? '*';
        $doc = $this->send(
            'PUT',
            '/api/v1/admin/pages/' . $child['id'] . '/document',
            ['document' => \Nexis\Builder\BlockDocument::empty()->toArray()],
            ['If-Match' => is_string($hash) && $hash !== '' ? $hash : '*'],
        );
        self::assertSame(200, $doc->getStatusCode(), (string) $doc->getBody());

        $revisions = $this->send('GET', '/api/v1/admin/pages/' . $child['id'] . '/revisions');
        self::assertSame(200, $revisions->getStatusCode(), (string) $revisions->getBody());
        $list = $this->decode($revisions)['data'];
        self::assertIsArray($list);
        self::assertGreaterThanOrEqual(1, count($list));
        self::assertArrayHasKey('revisionId', $list[0]);
        self::assertArrayHasKey('documentHash', $list[0]);
        self::assertArrayNotHasKey('document', $list[0]);

        $patched = $this->send('PATCH', '/api/v1/admin/pages/' . $child['id'], [
            'parentId' => $parent['id'],
        ]);
        self::assertSame(200, $patched->getStatusCode(), (string) $patched->getBody());
        $data = $this->decode($patched)['data'];
        self::assertSame($parent['id'], $data['parentId']);
        self::assertStringContainsString(trim((string) $parent['path'], '/'), (string) $data['path']);

        $cleared = $this->send('PATCH', '/api/v1/admin/pages/' . $child['id'], [
            'parentId' => null,
        ]);
        self::assertSame(200, $cleared->getStatusCode(), (string) $cleared->getBody());
        self::assertNull($this->decode($cleared)['data']['parentId']);

        $self = $this->send('PATCH', '/api/v1/admin/pages/' . $parent['id'], [
            'parentId' => $parent['id'],
        ]);
        self::assertSame(422, $self->getStatusCode());
        self::assertSame(ApiError::INVALID_REQUEST, $this->decode($self)['error']['code'] ?? null);

        $public = $this->app->handle(new ServerRequest(
            'GET',
            'http://localhost/nexis/api/v1/public/menus?handle=primary&locale=' . $this->site->defaultSiteLocale()->locale,
            [],
            null,
            '1.1',
            ['SCRIPT_NAME' => '/nexis/index.php'],
        ));
        self::assertSame(200, $public->getStatusCode(), (string) $public->getBody());
        $menu = $this->decode($public)['data'];
        self::assertSame('primary', $menu['handle']);
        self::assertIsArray($menu['items']);
    }

    public function testMenusGetAndPut(): void
    {
        $locale = $this->site->defaultSiteLocale()->locale;
        $before = $this->send('GET', '/api/v1/admin/menus?handle=footer&locale=' . $locale);
        self::assertSame(200, $before->getStatusCode(), (string) $before->getBody());
        $original = $this->decode($before)['data'];
        self::assertSame('footer', $original['handle']);
        self::assertSame($locale, $original['locale']);
        self::assertIsArray($original['items']);

        try {
            self::assertSame(422, $this->send('GET', '/api/v1/admin/menus?handle=nope')->getStatusCode());
            self::assertSame(422, $this->send('GET', '/api/v1/admin/menus?locale=zz')->getStatusCode());

            $saved = $this->send('PUT', '/api/v1/admin/menus', [
                'handle' => 'footer',
                'locale' => $locale,
                'items' => [
                    ['label' => 'P1 Extern', 'url' => 'https://example.com'],
                    ['label' => 'P1 Unterpunkt', 'url' => '/p1-unter', 'parent' => 0],
                ],
            ]);
            self::assertSame(200, $saved->getStatusCode(), (string) $saved->getBody());
            $items = $this->decode($saved)['data']['items'];
            self::assertCount(2, $items);
            self::assertSame('P1 Extern', $items[0]['label']);
            self::assertNull($items[0]['parent']);
            self::assertSame('P1 Unterpunkt', $items[1]['label']);
            self::assertSame(0, $items[1]['parent']);

            $read = $this->send('GET', '/api/v1/admin/menus?handle=footer&locale=' . $locale);
            self::assertSame(['P1 Extern', 'P1 Unterpunkt'], array_column($this->decode($read)['data']['items'], 'label'));

            foreach ([
                ['items' => [['label' => '']]],
                ['items' => [['label' => 'A', 'parent' => 5]]],
                ['items' => [['label' => 'A', 'parent' => 0]]],
                ['items' => [['label' => 'A', 'pageId' => \Nexis\Support\Uuid::v7()]]],
                ['items' => [['label' => 'A', 'color' => 'red']]],
                ['items' => 'nope'],
                ['handle' => 'sidebar', 'items' => []],
                ['locale' => 'zz', 'items' => []],
            ] as $body) {
                self::assertSame(422, $this->send('PUT', '/api/v1/admin/menus', $body)->getStatusCode(), json_encode($body, JSON_THROW_ON_ERROR));
            }
        } finally {
            $this->send('PUT', '/api/v1/admin/menus', [
                'handle' => 'footer',
                'locale' => $locale,
                'items' => array_map(static fn (array $item): array => [
                    'label' => $item['label'],
                    'pageId' => $item['pageId'],
                    'url' => $item['url'],
                    'parent' => $item['parent'],
                ], $original['items']),
            ]);
        }
    }

    public function testMenusNeedTheMenuScope(): void
    {
        $this->token = $this->tokenWithScopes([Permission::CONTENT_PAGE_EDIT]);

        foreach ([['GET', null], ['PUT', ['items' => []]]] as [$method, $body]) {
            $response = $this->send($method, '/api/v1/admin/menus', $body);
            self::assertSame(403, $response->getStatusCode(), $method);
            self::assertSame(
                [Permission::CONTENT_MENU_MANAGE],
                $this->decode($response)['error']['details']['requiredPermissions'] ?? null,
            );
        }
    }

    /**
     * Type `post` on purpose: page types would also land in the primary menu.
     *
     * @return array<string, mixed>
     */
    private function createPage(string $title): array
    {
        $response = $this->send('POST', '/api/v1/admin/pages', [
            'title' => $title,
            'type' => 'post',
        ]);
        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $page = $this->decode($response)['data'];
        self::assertIsArray($page);
        $this->pageIds[] = (string) $page['id'];

        return $page;
    }

    private function tinyPng(): UploadedFile
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true,
        );
        self::assertNotFalse($png);

        return new UploadedFile(
            Stream::create($png),
            strlen($png),
            UPLOAD_ERR_OK,
            'pixel.png',
            'image/png',
        );
    }

    /**
     * @param array<string, string> $fields
     */
    private function upload(UploadedFile $file, array $fields): ResponseInterface
    {
        return $this->app->handle(
            (new ServerRequest(
                'POST',
                'http://localhost/nexis/api/v1/admin/media',
                ['Authorization' => 'Bearer ' . $this->token],
                null,
                '1.1',
                ['SCRIPT_NAME' => '/nexis/index.php'],
            ))->withUploadedFiles(['file' => $file])->withParsedBody($fields),
        );
    }

    /**
     * @param array<string, mixed>|null $body
     */
    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $extraHeaders
     */
    private function send(string $method, string $path, ?array $body = null, array $extraHeaders = []): ResponseInterface
    {
        $headers = ['Authorization' => 'Bearer ' . $this->token] + $extraHeaders;
        $encoded = null;
        if ($body !== null) {
            $encoded = json_encode($body, JSON_THROW_ON_ERROR);
            $headers['Content-Type'] = 'application/json';
        }

        return $this->app->handle(new ServerRequest(
            $method,
            'http://localhost/nexis' . $path,
            $headers,
            $encoded,
            '1.1',
            ['SCRIPT_NAME' => '/nexis/index.php'],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $payload = json_decode((string) $response->getBody(), true);
        self::assertIsArray($payload, (string) $response->getBody());

        return $payload;
    }

    /**
     * @param list<string> $scopes
     */
    private function tokenWithScopes(array $scopes): string
    {
        $created = $this->app->container->get(ApiTokenStore::class)->create(
            $this->site->id,
            $this->editor->id,
            'PHPUnit P1 API',
            $scopes,
        );
        $this->tokenIds[] = $created->token->id;

        return $created->plaintext;
    }

    private function memberWithAllP1Rights(Site $site): ?User
    {
        $policy = $this->app->container->get(SitePolicy::class);
        foreach ($this->app->container->get(UserRepository::class)->listMembers($site->id) as $member) {
            $user = $member['user'];
            if ($policy->can($user, $site, Permission::CONTENT_PAGE_EDIT)
                && $policy->can($user, $site, Permission::CONTENT_PAGE_PUBLISH)
                && $policy->can($user, $site, Permission::CONTENT_MEDIA_MANAGE)
                && $policy->can($user, $site, Permission::CONTENT_MENU_MANAGE)
            ) {
                return $user;
            }
        }

        return null;
    }
}
