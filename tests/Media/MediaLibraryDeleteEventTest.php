<?php

declare(strict_types=1);

namespace Nexis\Tests\Media;

use Nexis\Event\EventDispatcher;
use Nexis\Event\MediaDeleted;
use Nexis\Media\MediaAsset;
use Nexis\Media\MediaId;
use Nexis\Media\MediaLibrary;
use Nexis\Media\MediaRepository;
use Nexis\Site\SiteId;
use PHPUnit\Framework\TestCase;

final class MediaLibraryDeleteEventTest extends TestCase
{
    public function testDeleteDispatchesMediaDeleted(): void
    {
        $asset = $this->asset();
        $repo = $this->createMock(MediaRepository::class);
        $repo->method('variantsFor')->willReturn([]);
        $repo->method('softDelete')->willReturn(true);

        $events = new EventDispatcher();
        /** @var list<MediaDeleted> $seen */
        $seen = [];
        $events->listen(MediaDeleted::class, static function (MediaDeleted $event) use (&$seen): void {
            $seen[] = $event;
        });

        $library = new MediaLibrary($repo, sys_get_temp_dir(), 10_485_760, 25_000_000, $events);

        self::assertTrue($library->delete($asset));
        self::assertCount(1, $seen);
        self::assertSame($asset->siteId->value, $seen[0]->siteId->value);
        self::assertSame($asset->id->value, $seen[0]->mediaId->value);
        self::assertSame('image/png', $seen[0]->mime);
        self::assertSame($asset->diskKey, $seen[0]->diskKey);
        self::assertSame('logo.png', $seen[0]->originalName);
    }

    public function testFailedDeleteDoesNotDispatch(): void
    {
        $repo = $this->createMock(MediaRepository::class);
        $repo->method('variantsFor')->willReturn([]);
        $repo->method('softDelete')->willReturn(false);

        $events = new EventDispatcher();
        $called = false;
        $events->listen(MediaDeleted::class, static function () use (&$called): void {
            $called = true;
        });

        $library = new MediaLibrary($repo, sys_get_temp_dir(), 10_485_760, 25_000_000, $events);

        self::assertFalse($library->delete($this->asset()));
        self::assertFalse($called);
    }

    private function asset(): MediaAsset
    {
        return new MediaAsset(
            new MediaId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0702'),
            new SiteId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0701'),
            'site/2026/11/nexis-test-missing.png',
            'logo.png',
            'Logo',
            'image/png',
            'png',
            10,
            1,
            1,
            'abc',
            new \DateTimeImmutable('2026-11-24 10:00:00', new \DateTimeZone('UTC')),
        );
    }
}
