<?php

declare(strict_types=1);

namespace Nexis\Queue;

/** Persistence behind {@see JobQueue} (database or Redis). */
interface JobQueueStore
{
    /**
     * @param array<string, mixed> $payload
     */
    public function push(string $queue, array $payload, int $delaySeconds = 0): void;

    /**
     * @return list<array{id: int, payload: array<string, mixed>, attempts: int}>
     */
    public function reserve(string $queue, int $limit = 10): array;

    public function delete(int $id): void;

    public function release(int $id, int $delaySeconds): void;

    /**
     * @param array<string, mixed> $payload
     */
    public function fail(int $id, string $queue, array $payload, string $exception): void;

    public function pendingCount(?string $queue = null): int;

    public function failedCount(?string $queue = null): int;

    public function reservedCount(): int;

    /**
     * @return list<array{queue: string, pending: int}>
     */
    public function pendingByQueue(): array;
}
