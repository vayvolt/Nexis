<?php

declare(strict_types=1);

namespace Nexis\Cache;

/** Adapter for predis/predis (optional dependency, so the client is held as a plain object). */
final class PredisRedisClient implements RedisClient
{
    /** @param object $client \Predis\Client */
    public function __construct(private object $client)
    {
    }

    public function get(string $key): ?string
    {
        $value = $this->call('get', $key);

        return is_string($value) ? $value : null;
    }

    public function setex(string $key, int $ttlSeconds, string $value): void
    {
        $this->call('setex', $key, $ttlSeconds, $value);
    }

    public function del(string ...$keys): void
    {
        if ($keys === []) {
            return;
        }
        $this->call('del', $keys);
    }

    public function sAdd(string $key, string $member): void
    {
        $this->call('sadd', $key, [$member]);
    }

    public function sMembers(string $key): array
    {
        $members = $this->call('smembers', $key);

        return is_array($members) ? array_values(array_map('strval', $members)) : [];
    }

    public function sRem(string $key, string $member): void
    {
        $this->call('srem', $key, [$member]);
    }

    public function incr(string $key): int
    {
        return (int) $this->call('incr', $key);
    }

    public function lPush(string $key, string $value): void
    {
        $this->call('lpush', $key, [$value]);
    }

    public function rPop(string $key): ?string
    {
        $value = $this->call('rpop', $key);

        return is_string($value) ? $value : null;
    }

    public function lLen(string $key): int
    {
        return (int) $this->call('llen', $key);
    }

    public function zAdd(string $key, float $score, string $member): void
    {
        $this->call('zadd', $key, [$member => $score]);
    }

    public function zRangeByScore(string $key, string $min, string $max, ?int $limit = null): array
    {
        $options = $limit !== null ? ['limit' => [0, max(0, $limit)]] : [];
        $members = $this->call('zrangebyscore', $key, $min, $max, $options);

        return is_array($members) ? array_values(array_map('strval', $members)) : [];
    }

    public function zRem(string $key, string ...$members): int
    {
        if ($members === []) {
            return 0;
        }

        return (int) $this->call('zrem', $key, $members);
    }

    public function zCard(string $key): int
    {
        return (int) $this->call('zcard', $key);
    }

    public function hSet(string $key, string $field, string $value): void
    {
        $this->call('hset', $key, $field, $value);
    }

    public function hGet(string $key, string $field): ?string
    {
        $value = $this->call('hget', $key, $field);

        return is_string($value) ? $value : null;
    }

    public function hDel(string $key, string ...$fields): void
    {
        if ($fields === []) {
            return;
        }
        $this->call('hdel', $key, $fields);
    }

    public function hLen(string $key): int
    {
        return (int) $this->call('hlen', $key);
    }

    public function hGetAll(string $key): array
    {
        $all = $this->call('hgetall', $key);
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
        return (int) $this->call('hincrby', $key, $field, $by);
    }

    private function call(string $method, mixed ...$args): mixed
    {
        /** @var callable $callable */
        $callable = [$this->client, $method];

        return $callable(...$args);
    }
}
