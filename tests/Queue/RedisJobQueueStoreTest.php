<?php

declare(strict_types=1);

namespace Nexis\Tests\Queue;

use DateTimeImmutable;
use DateTimeZone;
use Nexis\Queue\JobQueue;
use Nexis\Queue\RedisJobQueueStore;
use Nexis\Support\Clock;
use Nexis\Tests\Support\InMemoryRedisClient;
use PHPUnit\Framework\TestCase;

final class RedisJobQueueStoreTest extends TestCase
{
    public function testPushReserveFailAndCounts(): void
    {
        $clock = new class implements Clock {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-11-23 12:00:00', new DateTimeZone('UTC'));
            }
        };
        $queue = new JobQueue(new RedisJobQueueStore(new InMemoryRedisClient(), $clock, 't:'));

        $queue->push('mail', ['type' => 'a']);
        $queue->push('mail', ['type' => 'b']);
        $queue->push('default', ['type' => 'c']);

        self::assertSame(3, $queue->pendingCount());
        $jobs = $queue->reserve('mail', 1);
        self::assertCount(1, $jobs);
        self::assertSame(['type' => 'a'], $jobs[0]['payload']);
        self::assertSame(1, $jobs[0]['attempts']);
        self::assertSame(1, $queue->reservedCount());
        self::assertSame(3, $queue->pendingCount());
        self::assertSame(
            [
                ['queue' => 'mail', 'pending' => 2],
                ['queue' => 'default', 'pending' => 1],
            ],
            $queue->pendingByQueue(),
        );

        $queue->fail($jobs[0]['id'], 'mail', $jobs[0]['payload'], 'boom');
        self::assertSame(0, $queue->reservedCount());
        self::assertSame(2, $queue->pendingCount());
        self::assertSame(1, $queue->failedCount());
        self::assertSame(1, $queue->failedCount('mail'));
        self::assertSame(0, $queue->failedCount('other'));
    }

    public function testDelayedJobBecomesReadyAfterClockAdvances(): void
    {
        $now = new DateTimeImmutable('2026-11-23 12:00:00', new DateTimeZone('UTC'));
        $clock = new class ($now) implements Clock {
            public function __construct(private DateTimeImmutable $now)
            {
            }

            public function now(): DateTimeImmutable
            {
                return $this->now;
            }

            public function advance(int $seconds): void
            {
                $this->now = $this->now->modify('+' . $seconds . ' seconds');
            }
        };
        $store = new RedisJobQueueStore(new InMemoryRedisClient(), $clock, 'd:');
        $queue = new JobQueue($store);

        $queue->push('mail', ['type' => 'later'], 60);
        self::assertSame([], $queue->reserve('mail', 1));
        self::assertSame(1, $queue->pendingCount('mail'));

        $clock->advance(60);
        $jobs = $queue->reserve('mail', 1);
        self::assertCount(1, $jobs);
        self::assertSame(['type' => 'later'], $jobs[0]['payload']);

        $queue->release($jobs[0]['id'], 30);
        self::assertSame(0, $queue->reservedCount());
        self::assertSame([], $queue->reserve('mail', 1));
        $clock->advance(30);
        self::assertCount(1, $queue->reserve('mail', 1));
    }
}
