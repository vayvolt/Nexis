<?php

declare(strict_types=1);

namespace Nexis\Tests\Support;

use Nexis\Cache\RedisClient;

/** In-memory Redis double for unit tests (page cache + job queue). */
class InMemoryRedisClient implements RedisClient
{
    /** @var array<string, string> */
    public array $strings = [];
    /** @var array<string, int> */
    public array $ttls = [];
    /** @var array<string, array<string, true>> */
    public array $sets = [];
    /** @var array<string, list<string>> */
    public array $lists = [];
    /** @var array<string, array<string, float>> */
    public array $zsets = [];
    /** @var array<string, array<string, string>> */
    public array $hashes = [];

    public function get(string $key): ?string
    {
        return $this->strings[$key] ?? null;
    }

    public function setex(string $key, int $ttlSeconds, string $value): void
    {
        $this->strings[$key] = $value;
        $this->ttls[$key] = $ttlSeconds;
    }

    public function del(string ...$keys): void
    {
        foreach ($keys as $key) {
            unset(
                $this->strings[$key],
                $this->ttls[$key],
                $this->sets[$key],
                $this->lists[$key],
                $this->zsets[$key],
                $this->hashes[$key],
            );
        }
    }

    public function sAdd(string $key, string $member): void
    {
        $this->sets[$key][$member] = true;
    }

    public function sMembers(string $key): array
    {
        return array_map('strval', array_keys($this->sets[$key] ?? []));
    }

    public function sRem(string $key, string $member): void
    {
        unset($this->sets[$key][$member]);
        if (($this->sets[$key] ?? null) === []) {
            unset($this->sets[$key]);
        }
    }

    public function incr(string $key): int
    {
        $current = (int) ($this->strings[$key] ?? '0');
        $current++;
        $this->strings[$key] = (string) $current;

        return $current;
    }

    public function lPush(string $key, string $value): void
    {
        if (!isset($this->lists[$key])) {
            $this->lists[$key] = [];
        }
        array_unshift($this->lists[$key], $value);
    }

    public function rPop(string $key): ?string
    {
        if (($this->lists[$key] ?? []) === []) {
            return null;
        }

        return array_pop($this->lists[$key]);
    }

    public function lLen(string $key): int
    {
        return count($this->lists[$key] ?? []);
    }

    public function zAdd(string $key, float $score, string $member): void
    {
        $this->zsets[$key][$member] = $score;
    }

    public function zRangeByScore(string $key, string $min, string $max, ?int $limit = null): array
    {
        $minScore = $min === '-inf' ? -INF : (float) $min;
        $maxScore = $max === '+inf' ? INF : (float) $max;
        $matched = [];
        foreach ($this->zsets[$key] ?? [] as $member => $score) {
            if ($score >= $minScore && $score <= $maxScore) {
                $matched[] = ['m' => (string) $member, 's' => $score];
            }
        }
        usort($matched, static fn (array $a, array $b): int => $a['s'] <=> $b['s']);
        $ids = array_column($matched, 'm');
        if ($limit !== null) {
            $ids = array_slice($ids, 0, max(0, $limit));
        }

        return array_values($ids);
    }

    public function zRem(string $key, string ...$members): int
    {
        $removed = 0;
        foreach ($members as $member) {
            if (isset($this->zsets[$key][$member])) {
                unset($this->zsets[$key][$member]);
                $removed++;
            }
        }
        if (($this->zsets[$key] ?? null) === []) {
            unset($this->zsets[$key]);
        }

        return $removed;
    }

    public function zCard(string $key): int
    {
        return count($this->zsets[$key] ?? []);
    }

    public function hSet(string $key, string $field, string $value): void
    {
        $this->hashes[$key][$field] = $value;
    }

    public function hGet(string $key, string $field): ?string
    {
        return $this->hashes[$key][$field] ?? null;
    }

    public function hDel(string $key, string ...$fields): void
    {
        foreach ($fields as $field) {
            unset($this->hashes[$key][$field]);
        }
        if (($this->hashes[$key] ?? null) === []) {
            unset($this->hashes[$key]);
        }
    }

    public function hLen(string $key): int
    {
        return count($this->hashes[$key] ?? []);
    }

    public function hGetAll(string $key): array
    {
        return $this->hashes[$key] ?? [];
    }

    public function hIncrBy(string $key, string $field, int $by): int
    {
        $current = (int) ($this->hashes[$key][$field] ?? '0');
        $current += $by;
        $this->hashes[$key][$field] = (string) $current;

        return $current;
    }
}
