<?php

declare(strict_types=1);

namespace Nexis\Queue;

/** Application-facing job queue; delegates to a {@see JobQueueStore} (database or Redis). */
final class JobQueue
{
    public function __construct(
        private JobQueueStore $store,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function push(string $queue, array $payload, int $delaySeconds = 0): void
    {
        $this->store->push($queue, $payload, $delaySeconds);
    }

    /**
     * @return list<array{id: int, payload: array<string, mixed>, attempts: int}>
     *
     * @phpstan-impure
     */
    public function reserve(string $queue, int $limit = 10): array
    {
        return $this->store->reserve($queue, $limit);
    }

    public function delete(int $id): void
    {
        $this->store->delete($id);
    }

    public function release(int $id, int $delaySeconds): void
    {
        $this->store->release($id, $delaySeconds);
    }

    /**
     * Move a job to failed storage and remove it from the queue.
     *
     * @param array<string, mixed> $payload
     */
    public function fail(int $id, string $queue, array $payload, string $exception): void
    {
        $this->store->fail($id, $queue, $payload, $exception);
    }

    public function pendingCount(?string $queue = null): int
    {
        return $this->store->pendingCount($queue);
    }

    public function failedCount(?string $queue = null): int
    {
        return $this->store->failedCount($queue);
    }

    public function reservedCount(): int
    {
        return $this->store->reservedCount();
    }

    /**
     * @return list<array{queue: string, pending: int}>
     */
    public function pendingByQueue(): array
    {
        return $this->store->pendingByQueue();
    }
}
