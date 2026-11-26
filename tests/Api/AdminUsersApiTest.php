<?php

declare(strict_types=1);

namespace Nexis\Tests\Api;

use Nexis\Api\ApiError;
use Nexis\Api\ApiTokenStore;
use Nexis\Auth\Permission;
use Nexis\Auth\SitePolicy;
use Nexis\Auth\User;
use Nexis\Auth\UserRepository;
use Nexis\Event\EventDispatcher;
use Nexis\Event\UserInvited;
use Nexis\Kernel\Application;
use Nexis\Site\Site;
use Nexis\Site\SiteRepository;
use Nexis\Tests\Support\BootsApplication;
use Nyholm\Psr7\ServerRequest;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * `GET /users`, `GET /users/{id}` and the `/invites` endpoints with `users.manage` scoped tokens.
 */
final class AdminUsersApiTest extends TestCase
{
    use BootsApplication;

    private Application $app;
    private Site $site;
    private User $manager;
    private string $token;

    /** @var list<string> */
    private array $inviteIds = [];

    /** @var list<string> */
    private array $tokenIds = [];

    private mixed $previousMailTransport = null;

    protected function setUp(): void
    {
        // Never talk to a real SMTP server from tests.
        $this->previousMailTransport = $_ENV['MAIL_TRANSPORT'] ?? null;
        $_ENV['MAIL_TRANSPORT'] = 'log';
        $_SERVER['MAIL_TRANSPORT'] = 'log';
        putenv('MAIL_TRANSPORT=log');

        $this->app = $this->bootApp();
        $site = $this->app->container->get(SiteRepository::class)->installed();
        if ($site === null) {
            self::markTestSkipped('No site installed.');
        }
        $this->site = $site;

        $manager = $this->memberWithUsersManage($site);
        if ($manager === null) {
            self::markTestSkipped('No member with users.manage.');
        }
        $this->manager = $manager;
        $this->token = $this->tokenWithScopes([Permission::USERS_MANAGE]);
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $pdo = $this->app->container->get(PDO::class);
            foreach ($this->inviteIds as $id) {
                $pdo->prepare('DELETE FROM user_invites WHERE id = ?')->execute([$id]);
            }
            foreach ($this->tokenIds as $id) {
                $pdo->prepare('DELETE FROM api_tokens WHERE id = ?')->execute([$id]);
            }
        }
        $this->inviteIds = [];
        $this->tokenIds = [];

        if ($this->previousMailTransport === null) {
            unset($_ENV['MAIL_TRANSPORT'], $_SERVER['MAIL_TRANSPORT']);
            putenv('MAIL_TRANSPORT');
        } else {
            $_ENV['MAIL_TRANSPORT'] = $this->previousMailTransport;
            $_SERVER['MAIL_TRANSPORT'] = $this->previousMailTransport;
            putenv('MAIL_TRANSPORT=' . $this->previousMailTransport);
        }
    }

    public function testUsersListAndShow(): void
    {
        $list = $this->send('GET', '/api/v1/admin/users');
        self::assertSame(200, $list->getStatusCode(), (string) $list->getBody());
        $payload = $this->decode($list);
        self::assertGreaterThanOrEqual(1, $payload['meta']['count']);

        $row = null;
        foreach ($payload['data'] as $candidate) {
            if ($candidate['id'] === $this->manager->id->value) {
                $row = $candidate;
            }
        }
        self::assertNotNull($row, 'manager is listed');
        self::assertSame($this->manager->email, $row['email']);
        self::assertSame($this->manager->displayName, $row['name']);
        self::assertIsArray($row['roles']);
        self::assertArrayNotHasKey('passwordHash', $row);
        self::assertArrayNotHasKey('totpSecret', $row);

        $one = $this->send('GET', '/api/v1/admin/users/' . $this->manager->id->value);
        self::assertSame(200, $one->getStatusCode());
        self::assertSame($this->manager->id->value, $this->decode($one)['data']['id']);

        $missing = $this->send('GET', '/api/v1/admin/users/0193f0a0-7c2a-7e11-9c00-000000000000');
        self::assertSame(404, $missing->getStatusCode());
        self::assertSame('user.not_found', $this->decode($missing)['error']['code'] ?? null);
    }

    public function testInviteCreateListAndRevoke(): void
    {
        $seen = [];
        $this->app->container->get(EventDispatcher::class)->listen(
            UserInvited::class,
            static function (UserInvited $event) use (&$seen): void {
                $seen[] = $event;
            },
        );

        $email = 'api-invite-' . bin2hex(random_bytes(4)) . '@example.test';
        $created = $this->send('POST', '/api/v1/admin/invites', ['email' => strtoupper($email), 'role' => 'editor']);
        self::assertSame(201, $created->getStatusCode(), (string) $created->getBody());
        $invite = $this->decode($created)['data'];
        $this->inviteIds[] = (string) $invite['id'];
        self::assertSame($email, $invite['email']);
        self::assertSame('editor', $invite['role']['slug']);
        self::assertStringContainsString('/account/invite?token=', (string) $invite['acceptUrl']);

        self::assertCount(1, $seen);
        self::assertSame($invite['id'], $seen[0]->inviteId);
        self::assertSame($email, $seen[0]->email);
        self::assertSame('editor', $seen[0]->role);
        self::assertSame($this->manager->id->value, $seen[0]->actorId->value);

        $list = $this->decode($this->send('GET', '/api/v1/admin/invites'));
        $ids = array_column($list['data'], 'id');
        self::assertContains($invite['id'], $ids);
        foreach ($list['data'] as $row) {
            self::assertArrayNotHasKey('acceptUrl', $row, 'token link is only returned on creation');
        }

        $revoked = $this->send('DELETE', '/api/v1/admin/invites/' . $invite['id']);
        self::assertSame(200, $revoked->getStatusCode(), (string) $revoked->getBody());
        self::assertTrue($this->decode($revoked)['data']['revoked']);
        self::assertNotContains($invite['id'], array_column($this->decode($this->send('GET', '/api/v1/admin/invites'))['data'], 'id'));

        $again = $this->send('DELETE', '/api/v1/admin/invites/' . $invite['id']);
        self::assertSame(404, $again->getStatusCode());
        self::assertSame('invite.not_found', $this->decode($again)['error']['code'] ?? null);
    }

    public function testInviteValidation(): void
    {
        $badEmail = $this->send('POST', '/api/v1/admin/invites', ['email' => 'not-an-email']);
        self::assertSame(422, $badEmail->getStatusCode());
        self::assertSame(ApiError::INVALID_REQUEST, $this->decode($badEmail)['error']['code'] ?? null);

        $badRole = $this->send('POST', '/api/v1/admin/invites', ['email' => 'role-check@example.test', 'role' => 'no-such-role']);
        self::assertSame(422, $badRole->getStatusCode());
        self::assertIsArray($this->decode($badRole)['error']['details']['allowed'] ?? null);

        $unknown = $this->send('POST', '/api/v1/admin/invites', ['email' => 'x@example.test', 'isPlatformAdmin' => true]);
        self::assertSame(422, $unknown->getStatusCode());
        self::assertSame(['isPlatformAdmin'], $this->decode($unknown)['error']['details']['unknownFields'] ?? null);

        $taken = $this->send('POST', '/api/v1/admin/invites', ['email' => $this->manager->email]);
        self::assertSame(409, $taken->getStatusCode());
        self::assertSame('user.email_taken', $this->decode($taken)['error']['code'] ?? null);
    }

    public function testEndpointsNeedUsersManageScope(): void
    {
        $this->token = $this->tokenWithScopes([Permission::CONTENT_PAGE_EDIT]);

        foreach ([
            ['GET', '/api/v1/admin/users', null],
            ['GET', '/api/v1/admin/users/' . $this->manager->id->value, null],
            ['GET', '/api/v1/admin/invites', null],
            ['POST', '/api/v1/admin/invites', ['email' => 'scope@example.test']],
            ['DELETE', '/api/v1/admin/invites/0193f0a0-7c2a-7e11-9c00-000000000000', null],
        ] as [$method, $path, $body]) {
            $response = $this->send($method, $path, $body);
            self::assertSame(403, $response->getStatusCode(), $method . ' ' . $path);
            self::assertSame(
                [Permission::USERS_MANAGE],
                $this->decode($response)['error']['details']['requiredPermissions'] ?? null,
            );
        }
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function send(string $method, string $path, ?array $body = null): ResponseInterface
    {
        $headers = ['Authorization' => 'Bearer ' . $this->token];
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
            $this->manager->id,
            'PHPUnit users API',
            $scopes,
        );
        $this->tokenIds[] = $created->token->id;

        return $created->plaintext;
    }

    private function memberWithUsersManage(Site $site): ?User
    {
        $policy = $this->app->container->get(SitePolicy::class);
        foreach ($this->app->container->get(UserRepository::class)->listMembers($site->id) as $member) {
            if ($policy->can($member['user'], $site, Permission::USERS_MANAGE)) {
                return $member['user'];
            }
        }

        return null;
    }
}
