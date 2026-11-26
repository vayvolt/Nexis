<?php

declare(strict_types=1);

namespace Nexis\Cache;

/**
 * Minimal Redis surface for {@see RedisPageCacheStore} and {@see \Nexis\Queue\RedisJobQueueStore}.
 */
interface RedisClient
{
    public function get(string $key): ?string;

    public function setex(string $key, int $ttlSeconds, string $value): void;

    public function del(string ...$keys): void;

    public function sAdd(string $key, string $member): void;

    /** @return list<string> */
    public function sMembers(string $key): array;

    public function sRem(string $key, string $member): void;

    public function incr(string $key): int;

    public function lPush(string $key, string $value): void;

    public function rPop(string $key): ?string;

    public function lLen(string $key): int;

    public function zAdd(string $key, float $score, string $member): void;

    /**
     * @return list<string>
     */
    public function zRangeByScore(string $key, string $min, string $max, ?int $limit = null): array;

    /** @return int Number of members removed */
    public function zRem(string $key, string ...$members): int;

    public function zCard(string $key): int;

    public function hSet(string $key, string $field, string $value): void;

    public function hGet(string $key, string $field): ?string;

    public function hDel(string $key, string ...$fields): void;

    public function hLen(string $key): int;

    /** @return array<string, string> */
    public function hGetAll(string $key): array;

    public function hIncrBy(string $key, string $field, int $by): int;
}
