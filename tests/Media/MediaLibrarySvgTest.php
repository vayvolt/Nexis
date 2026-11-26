<?php

declare(strict_types=1);

namespace Nexis\Tests\Media;

use Nexis\Media\MediaAsset;
use Nexis\Media\MediaLibrary;
use Nexis\Media\MediaRepository;
use Nexis\Site\SiteId;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use PHPUnit\Framework\TestCase;

final class MediaLibrarySvgTest extends TestCase
{
    public function testStoresSanitizedSvg(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nexis-svg-' . bin2hex(random_bytes(4));
        mkdir($dir, 0775, true);
        $repo = $this->createMock(MediaRepository::class);
        $repo->expects(self::once())->method('save')->with(self::callback(
            static function (MediaAsset $asset): bool {
                return $asset->mime === 'image/svg+xml' && $asset->extension === 'svg';
            },
        ));
        $repo->method('variantsFor')->willReturn([]);

        $library = new MediaLibrary($repo, $dir);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>evil()</script><rect width="1" height="1"/></svg>';
        $file = new UploadedFile(Stream::create($svg), strlen($svg), UPLOAD_ERR_OK, 'icon.svg', 'image/svg+xml');

        $asset = $library->store(new SiteId('0193f0a0-7c2a-7e11-9c00-5f3c1a9b0601'), $file, 'Icon');
        $path = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $asset->diskKey);
        self::assertFileExists($path);
        $stored = (string) file_get_contents($path);
        self::assertStringNotContainsString('<script', $stored);
        self::assertStringContainsString('<rect', $stored);

        $this->removeTree($dir);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($full)) {
                $this->removeTree($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($path);
    }
}
