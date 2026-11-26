<?php

declare(strict_types=1);

namespace Nexis\Tests\Update;

use Nexis\Infrastructure\Backup\LogicalBackup;
use Nexis\Infrastructure\Database\Migrator;
use Nexis\Kernel\Config;
use Nexis\Plugin\MarketplaceClient;
use Nexis\Security\SecretBox;
use Nexis\Site\MaintenanceMode;
use Nexis\Site\PdoSiteSettingsRepository;
use Nexis\Update\CmsPackageUpdater;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class CmsPackageInspectTest extends TestCase
{
    private string $root;
    private string $zipPath;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nexis-cms-inspect-' . bin2hex(random_bytes(4));
        mkdir($this->root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'tmp', 0775, true);
        $this->zipPath = $this->root . DIRECTORY_SEPARATOR . 'fixture.zip';
        $_ENV['APP_KEY'] ??= bin2hex(random_bytes(32));
    }

    protected function tearDown(): void
    {
        $this->deleteTree($this->root);
    }

    public function testInspectLocalZipReadsVersionAndPhpRequirement(): void
    {
        $this->writeCmsZip('1.2.3', '^8.4');
        $meta = $this->updater()->inspectLocalZip($this->zipPath);

        self::assertSame('1.2.3', $meta['version']);
        self::assertSame('^8.4', $meta['phpRequirement']);
    }

    public function testInspectLocalZipRejectsIncompletePackage(): void
    {
        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('nexis/index.php', '<?php');
        $zip->close();

        $this->expectException(RuntimeException::class);
        $this->updater()->inspectLocalZip($this->zipPath);
    }

    private function updater(): CmsPackageUpdater
    {
        $pdo = new PDO('sqlite::memory:');
        $settings = new PdoSiteSettingsRepository(
            $pdo,
            new SecretBox(Config::load($this->root)),
        );

        return new CmsPackageUpdater(
            Config::load($this->root),
            new MarketplaceClient('https://example.test', null, '0.0.0', $this->root . '/storage/tmp'),
            new LogicalBackup($this->root),
            new Migrator($pdo, $this->root . '/missing-schema.sql'),
            new MaintenanceMode($settings),
        );
    }

    private function writeCmsZip(string $version, string $phpReq): void
    {
        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('nexis/index.php', "<?php\n");
        $zip->addFromString('nexis/src/.keep', '');
        $zip->addFromString('nexis/config/.keep', '');
        $zip->addFromString('nexis/resources/.keep', '');
        $zip->addFromString(
            'nexis/src/Kernel/Nexis.php',
            "<?php\nnamespace Nexis\\Kernel;\nfinal class Nexis\n{\n    public const VERSION = '{$version}';\n}\n",
        );
        $zip->addFromString(
            'nexis/composer.json',
            json_encode(['require' => ['php' => $phpReq]], JSON_THROW_ON_ERROR),
        );
        $zip->close();
    }

    private function deleteTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->deleteTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
