<?php

declare(strict_types=1);

namespace Nexis\Queue;

use Nexis\Cache\RedisClient;
use Nexis\Support\Clock;

/**
 * Redis-backed job queue.
 *
 * Keys (prefix defaults to nexis:):
 * - `{prefix}q:id` INCR sequence
 * - `{prefix}q:queues` SET of queue names
 * - `{prefix}q:ready:{queue}` LIST of job ids (FIFO via RPOP)
 * - `{prefix}q:delayed:{queue}` ZSET score=available_at unix, member=job id
 * - `{prefix}q:reserved:{queue}` HASH job id → reserved_at unix
 * - `{prefix}q:job:{id}` HASH fields: queue, payload, attempts, available_at, created_at
 * - `{prefix}q:failed` LIST of JSON records
 */
final class RedisJobQueueStore implements JobQueueStore
{
    public function __construct(
        private RedisClient $redis,
        private Clock $clock,
        private string $prefix = 'nexis:',
    ) {
    }

    public function push(string $queue, array $payload, int $delaySeconds = 0): void
    {
        $id = $this->redis->incr($this->prefix . 'q:id');
        $now = $this->clock->now();
        $availableAt = $now->modify('+' . max(0, $delaySeconds) . ' seconds');
        $jobKey = $this->jobKey($id);
        $this->redis->hSet($jobKey, 'queue', $queue);
        $this->redis->hSet($jobKey, 'payload', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $this->redis->hSet($jobKey, 'attempts', '0');
        $this->redis->hSet($jobKey, 'available_at', (string) $availableAt->getTimestamp());
        $this->redis->hSet($jobKey, 'created_at', (string) $now->getTimestamp());
        $this->redis->sAdd($this->prefix . 'q:queues', $queue);

        if ($delaySeconds > 0) {
            $this->redis->zAdd($this->delayedKey($queue), (float) $availableAt->getTimestamp(), (string) $id);
        } else {
            $this->redis->lPush($this->readyKey($queue), (string) $id);
        }
    }

    public function reserve(string $queue, int $limit = 10): array
    {
        $this->promoteDelayed($queue);
        $limit = max(1, $limit);
        $now = (string) $this->clock->now()->getTimestamp();
        $rows = [];
        for ($i = 0; $i < $limit; $i++) {
            $idRaw = $this->redis->rPop($this->readyKey($queue));
            if ($idRaw === null || $idRaw === '') {
                break;
            }
            $id = (int) $idRaw;
            $jobKey = $this->jobKey($id);
            $payloadRaw = $this->redis->hGet($jobKey, 'payload');
            if ($payloadRaw === null) {
                $this->redis->hDel($this->reservedKey($queue), (string) $id);
                continue;
            }
            $decoded = json_decode($payloadRaw, true);
            if (!is_array($decoded)) {
                $this->delete($id);
                continue;
            }
            $attempts = $this->redis->hIncrBy($jobKey, 'attempts', 1);
            $this->redis->hSet($this->reservedKey($queue), (string) $id, $now);
            /** @var array<string, mixed> $decoded */
            $rows[] = [
                'id' => $id,
                'payload' => $decoded,
                'attempts' => $attempts,
            ];
        }

        return $rows;
    }

    public function delete(int $id): void
    {
        $jobKey = $this->jobKey($id);
        $queue = $this->redis->hGet($jobKey, 'queue');
        $this->redis->del($jobKey);
        if ($queue !== null && $queue !== '') {
            $this->redis->hDel($this->reservedKey($queue), (string) $id);
            $this->redis->zRem($this->delayedKey($queue), (string) $id);
            // Ready list: leave orphan ids; reserve skips missing job hashes.
        }
    }

    public function release(int $id, int $delaySeconds): void
    {
        $jobKey = $this->jobKey($id);
        $queue = $this->redis->hGet($jobKey, 'queue');
        if ($queue === null || $queue === '') {
            return;
        }
        $this->redis->hDel($this->reservedKey($queue), (string) $id);
        $availableAt = $this->clock->now()->modify('+' . max(0, $delaySeconds) . ' seconds');
        $this->redis->hSet($jobKey, 'available_at', (string) $availableAt->getTimestamp());
        if ($delaySeconds > 0) {
            $this->redis->zAdd($this->delayedKey($queue), (float) $availableAt->getTimestamp(), (string) $id);
        } else {
            $this->redis->lPush($this->readyKey($queue), (string) $id);
        }
    }

    public function fail(int $id, string $queue, array $payload, string $exception): void
    {
        $record = json_encode([
            'id' => $id,
            'queue' => $queue,
            'payload' => $payload,
            'exception' => mb_substr($exception, 0, 65000),
            'failed_at' => $this->clock->now()->format('Y-m-d H:i:s.v'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->redis->lPush($this->prefix . 'q:failed', $record);
        $this->redis->hIncrBy($this->prefix . 'q:failed:byq', $queue, 1);
        $this->delete($id);
    }

    public function pendingCount(?string $queue = null): int
    {
        if ($queue !== null && $queue !== '') {
            return $this->queuePending($queue);
        }
        $total = 0;
        foreach ($this->redis->sMembers($this->prefix . 'q:queues') as $name) {
            $total += $this->queuePending($name);
        }

        return $total;
    }

    public function failedCount(?string $queue = null): int
    {
        if ($queue === null || $queue === '') {
            return $this->redis->lLen($this->prefix . 'q:failed');
        }

        return (int) ($this->redis->hGet($this->prefix . 'q:failed:byq', $queue) ?? '0');
    }

    public function reservedCount(): int
    {
        $total = 0;
        foreach ($this->redis->sMembers($this->prefix . 'q:queues') as $name) {
            $total += $this->redis->hLen($this->reservedKey($name));
        }

        return $total;
    }

    public function pendingByQueue(): array
    {
        $out = [];
        foreach ($this->redis->sMembers($this->prefix . 'q:queues') as $name) {
            $pending = $this->queuePending($name);
            if ($pending > 0) {
                $out[] = ['queue' => $name, 'pending' => $pending];
            }
        }
        usort(
            $out,
            static function (array $a, array $b): int {
                return $b['pending'] <=> $a['pending'] ?: strcmp($a['queue'], $b['queue']);
            },
        );

        return $out;
    }

    private function promoteDelayed(string $queue): void
    {
        $now = (string) $this->clock->now()->getTimestamp();
        $delayed = $this->delayedKey($queue);
        foreach ($this->redis->zRangeByScore($delayed, '-inf', $now, 50) as $id) {
            if ($this->redis->zRem($delayed, $id) === 1) {
                $this->redis->lPush($this->readyKey($queue), $id);
            }
        }
    }

    private function queuePending(string $queue): int
    {
        return $this->redis->lLen($this->readyKey($queue))
            + $this->redis->zCard($this->delayedKey($queue))
            + $this->redis->hLen($this->reservedKey($queue));
    }

    private function jobKey(int $id): string
    {
        return $this->prefix . 'q:job:' . $id;
    }

    private function readyKey(string $queue): string
    {
        return $this->prefix . 'q:ready:' . $queue;
    }

    private function delayedKey(string $queue): string
    {
        return $this->prefix . 'q:delayed:' . $queue;
    }

    private function reservedKey(string $queue): string
    {
        return $this->prefix . 'q:reserved:' . $queue;
    }
}
