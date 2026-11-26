<?php

declare(strict_types=1);

namespace Nexis\Cache;

/** Adapter for the phpredis extension (`\Redis`). */
final class ExtRedisClient implements RedisClient
{
    public function __construct(private \Redis $client)
    {
    }

    public function get(string $key): ?string
    {
        $value = $this->client->get($key);

        return is_string($value) ? $value : null;
    }

    public function setex(string $key, int $ttlSeconds, string $value): void
    {
        $this->client->setex($key, $ttlSeconds, $value);
    }

    public function del(string ...$keys): void
    {
        if ($keys === []) {
            return;
        }
        $this->client->del($keys);
    }

    public function sAdd(string $key, string $member): void
    {
        $this->client->sAdd($key, $member);
    }

    public function sMembers(string $key): array
    {
        $members = $this->client->sMembers($key);

        return is_array($members) ? array_values(array_map('strval', $members)) : [];
    }

    public function sRem(string $key, string $member): void
    {
        $this->client->sRem($key, $member);
    }

    public function incr(string $key): int
    {
        return (int) $this->client->incr($key);
    }

    public function lPush(string $key, string $value): void
    {
        $this->client->lPush($key, $value);
    }

    public function rPop(string $key): ?string
    {
        $value = $this->client->rPop($key);

        return is_string($value) ? $value : null;
    }

    public function lLen(string $key): int
    {
        return (int) $this->client->lLen($key);
    }

    public function zAdd(string $key, float $score, string $member): void
    {
        $this->client->zAdd($key, $score, $member);
    }

    public function zRangeByScore(string $key, string $min, string $max, ?int $limit = null): array
    {
        $options = $limit !== null ? ['limit' => [0, max(0, $limit)]] : [];
        $members = $this->client->zRangeByScore($key, $min, $max, $options);

        return is_array($members) ? array_values(array_map('strval', $members)) : [];
    }

    public function zRem(string $key, string ...$members): int
    {
        if ($members === []) {
            return 0;
        }

        return (int) $this->client->zRem($key, ...$members);
    }

    public function zCard(string $key): int
    {
        return (int) $this->client->zCard($key);
    }

    public function hSet(string $key, string $field, string $value): void
    {
        $this->client->hSet($key, $field, $value);
    }

    public function hGet(string $key, string $field): ?string
    {
        $value = $this->client->hGet($key, $field);

        return is_string($value) ? $value : null;
    }

    public function hDel(string $key, string ...$fields): void
    {
        if ($fields === []) {
            return;
        }
        $this->client->hDel($key, ...$fields);
    }

    public function hLen(string $key): int
    {
        return (int) $this->client->hLen($key);
    }

    public function hGetAll(string $key): array
    {
        $all = $this->client->hGetAll($key);
        if (!is_array($all)) {
            return [];
        }
        $out = [];
        foreach ($all as $field => $value) {
            $out[(string) $field] = (string) $value;
        }

        return $out;
    }

    public function hIncrBy(string $key, string $field, int $by): int
    {
        return (int) $this->client->hIncrBy($key, $field, $by);
    }
}
