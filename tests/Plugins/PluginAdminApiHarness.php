<?php

declare(strict_types=1);

namespace Nexis\Tests\Plugins;

use Nexis\Api\ApiTokenStore;
use Nexis\Auth\SitePolicy;
use Nexis\Auth\User;
use Nexis\Auth\UserRepository;
use Nexis\Kernel\Application;
use Nexis\Site\Site;
use Nexis\Site\SiteRepository;
use Nexis\Tests\Support\BootsApplication;
use Nyholm\Psr7\ServerRequest;
use PDO;
use Psr\Http\Message\ResponseInterface;

/**
 * Shared plumbing for the plugin admin API tests: boot, skip when the plugin
 * or its table is unavailable, scoped Bearer token for a member holding the permission.
 */
trait PluginAdminApiHarness
{
    use BootsApplication;

    private Application $app;
    private Site $site;
    private User $member;
    private string $token = '';

    /** @var list<string> */
    private array $tokenIds = [];

    private function bootPluginApi(string $table, string $permission, string $probePath): void
    {
        $this->app = $this->bootApp();
        $pdo = $this->app->container->get(PDO::class);
        if ($pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->rowCount() === 0) {
            self::markTestSkipped('Plugin table ' . $table . ' missing (plugin not installed/migrated).');
        }
        $site = $this->app->container->get(SiteRepository::class)->installed();
        if ($site === null) {
            self::markTestSkipped('No site installed.');
        }
        $this->site = $site;

        $policy = $this->app->container->get(SitePolicy::class);
        $member = null;
        foreach ($this->app->container->get(UserRepository::class)->listMembers($site->id) as $row) {
            if ($policy->can($row['user'], $site, $permission)) {
                $member = $row['user'];
                break;
            }
        }
        if ($member === null) {
            self::markTestSkipped('No site member holds ' . $permission . '.');
        }
        $this->member = $member;
        $this->token = $this->tokenWithScopes([$permission]);

        // Plugin disabled: its routes are not registered and the router answers http.not_found.
        $probe = $this->send('GET', $probePath);
        $payload = json_decode((string) $probe->getBody(), true);
        if ($probe->getStatusCode() === 404 && ($payload['error']['code'] ?? null) === 'http.not_found') {
            self::markTestSkipped('Plugin routes not registered (plugin not enabled).');
        }
    }

    private function clearTokens(): void
    {
        if (isset($this->app)) {
            $pdo = $this->app->container->get(PDO::class);
            foreach ($this->tokenIds as $tokenId) {
                $pdo->prepare('DELETE FROM api_tokens WHERE id = ?')->execute([$tokenId]);
            }
        }
        $this->tokenIds = [];
    }

    /**
     * @param list<string> $scopes
     */
    private function tokenWithScopes(array $scopes): string
    {
        $created = $this->app->container->get(ApiTokenStore::class)->create(
            $this->site->id,
            $this->member->id,
            'PHPUnit plugin API',
            $scopes,
        );
        $this->tokenIds[] = $created->token->id;

        return $created->plaintext;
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
}
