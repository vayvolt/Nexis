<?php

declare(strict_types=1);

namespace Nexis\Tests\Webhook;

use Nexis\Auth\UserId;
use Nexis\Content\PageId;
use Nexis\Event\MediaDeleted;
use Nexis\Event\PageUpdated;
use Nexis\Event\UserInvited;
use Nexis\Event\UserRegistered;
use Nexis\Kernel\Config;
use Nexis\Media\MediaId;
use Nexis\Queue\JobQueue;
use Nexis\Queue\JobQueueStore;
use Nexis\Security\SecretBox;
use Nexis\Site\SiteId;
use Nexis\Support\Clock;
use Nexis\Webhook\WebhookClient;
use Nexis\Webhook\WebhookDispatcher;
use Nexis\Webhook\WebhookRepository;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class WebhookDispatcherDomainEventsTest extends TestCase
{
    private const SITE = '0193f0a0-7c2a-7e11-9c00-5f3c1a9b0801';

    private PDO $pdo;
    private WebhookDispatcher $dispatcher;

    /** @var WebhookClient&object{posted: list<array<string, mixed>>} */
    private WebhookClient $client;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec(
            'CREATE TABLE webhook_endpoints (
                id TEXT PRIMARY KEY, site_id TEXT, url TEXT, secret TEXT, events TEXT,
                is_active INTEGER, created_at TEXT, updated_at TEXT
            )',
        );
        $this->pdo->exec(
            'CREATE TABLE webhook_deliveries (
                id INTEGER PRIMARY KEY AUTOINCREMENT, endpoint_id TEXT, site_id TEXT, event_name TEXT,
                status TEXT, http_status INTEGER, error TEXT, attempts INTEGER, created_at TEXT
            )',
        );
        $this->pdo->prepare(
            'INSERT INTO webhook_endpoints (id, site_id, url, secret, events, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)',
        )->execute([
            'ep-1',
            self::SITE,
            'https://hooks.example.test/in',
            'plain-secret',
            json_encode(['page.updated', 'media.deleted', 'user.invited', 'user.registered'], JSON_THROW_ON_ERROR),
            '2026-11-24 10:00:00.000',
            '2026-11-24 10:00:00.000',
        ]);

        $clock = new class implements Clock {
            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2026-11-24 10:00:00.000', new \DateTimeZone('UTC'));
            }
        };
        $this->client = new class implements WebhookClient {
            /** @var list<array<string, mixed>> */
            public array $posted = [];

            public function post(string $url, string $secret, array $body): int
            {
                $this->posted[] = $body;

                return 200;
            }
        };
        $client = $this->client;
        $queue = new class implements JobQueueStore {
            public function push(string $queue, array $payload, int $delaySeconds = 0): void
            {
            }

            public function reserve(string $queue, int $limit = 10): array
            {
                return [];
            }

            public function delete(int $id): void
            {
            }

            public function release(int $id, int $delaySeconds): void
            {
            }

            public function fail(int $id, string $queue, array $payload, string $exception): void
            {
            }

            public function pendingCount(?string $queue = null): int
            {
                return 0;
            }

            public function failedCount(?string $queue = null): int
            {
                return 0;
            }

            public function reservedCount(): int
            {
                return 0;
            }

            public function pendingByQueue(): array
            {
                return [];
            }
        };

        $this->dispatcher = new WebhookDispatcher(
            new WebhookRepository($this->pdo, $clock, new SecretBox(new Config([], sys_get_temp_dir()))),
            new JobQueue($queue),
            $client,
            new NullLogger(),
        );
    }

    public function testPageUpdatedPayload(): void
    {
        $this->dispatcher->onPageUpdated(new PageUpdated(
            new SiteId(self::SITE),
            new PageId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0802'),
            'de',
            '/about',
            'About',
            new PageId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0803'),
            new UserId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0804'),
        ));

        self::assertSame([[
            'event' => 'page.updated',
            'site_id' => self::SITE,
            'page_id' => '0193f0a0-7c2a-7e11-9c00-5f3c1a9b0802',
            'locale' => 'de',
            'path' => '/about',
            'title' => 'About',
            'parent_id' => '0193f0a0-7c2a-7e11-9c00-5f3c1a9b0803',
            'actor_id' => '0193f0a0-7c2a-7e11-9c00-5f3c1a9b0804',
        ]], $this->client->posted);
    }

    public function testMediaDeletedPayload(): void
    {
        $this->dispatcher->onMediaDeleted(new MediaDeleted(
            new SiteId(self::SITE),
            new MediaId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0805'),
            'image/png',
            'site/2026/11/x.png',
            'x.png',
        ));

        self::assertSame([[
            'event' => 'media.deleted',
            'site_id' => self::SITE,
            'media_id' => '0193f0a0-7c2a-7e11-9c00-5f3c1a9b0805',
            'mime' => 'image/png',
            'disk_key' => 'site/2026/11/x.png',
            'original_name' => 'x.png',
        ]], $this->client->posted);
    }

    public function testUserInvitedPayload(): void
    {
        $this->dispatcher->onUserInvited(new UserInvited(
            new SiteId(self::SITE),
            'invite-1',
            'new@example.test',
            'editor',
            new UserId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0804'),
        ));

        self::assertSame([[
            'event' => 'user.invited',
            'site_id' => self::SITE,
            'invite_id' => 'invite-1',
            'email' => 'new@example.test',
            'role' => 'editor',
            'actor_id' => '0193f0a0-7c2a-7e11-9c00-5f3c1a9b0804',
        ]], $this->client->posted);
    }

    public function testUserRegisteredPayload(): void
    {
        $this->dispatcher->onUserRegistered(new UserRegistered(
            new SiteId(self::SITE),
            new UserId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0806'),
            'reg@example.test',
        ));

        self::assertSame([[
            'event' => 'user.registered',
            'site_id' => self::SITE,
            'user_id' => '0193f0a0-7c2a-7e11-9c00-5f3c1a9b0806',
            'email' => 'reg@example.test',
        ]], $this->client->posted);
    }

    public function testEndpointWithoutSubscriptionIsSkipped(): void
    {
        $this->pdo->exec("UPDATE webhook_endpoints SET events = '[\"page.published\"]'");

        $this->dispatcher->onUserRegistered(new UserRegistered(
            new SiteId(self::SITE),
            new UserId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0806'),
            'reg@example.test',
        ));

        self::assertSame([], $this->client->posted);
    }
}
