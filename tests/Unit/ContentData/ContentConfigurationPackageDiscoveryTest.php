<?php

declare(strict_types=1);

namespace Tests\\Unit\\ContentData;

use InvalidArgumentException;
use PHPUnit\\Framework\\TestCase;
use Rombt\\ThemeCore\\ContentData\\Configuration\\ContentConfigurationPackageDiscovery;
use RuntimeException;

final class ContentConfigurationPackageDiscoveryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'content-packages-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testDiscoversPackageAndReadsItsIdentifier(): void
    {
        $packagePath = $this->root . DIRECTORY_SEPARATOR . 'sample';
        mkdir($packagePath);
        file_put_contents($packagePath . DIRECTORY_SEPARATOR . 'package.php', "<?php return ['id' => 'sample-content'];");

        $packages = iterator_to_array((new ContentConfigurationPackageDiscovery())->discover($this->root));

        self::assertCount(1, $packages);
        self::assertSame('sample-content', $packages[0]->id()->value());
        self::assertSame($packagePath, $packages[0]->path());
    }

    public function testIgnoresDirectoriesWithoutPackageFile(): void
    {
        mkdir($this->root . DIRECTORY_SEPARATOR . 'not-a-package');

        self::assertSame([], iterator_to_array((new ContentConfigurationPackageDiscovery())->discover($this->root)));
    }

    public function testRejectsDuplicatePackageIdentifiers(): void
    {
        foreach (['first', 'second'] as $directory) {
            $path = $this->root . DIRECTORY_SEPARATOR . $directory;
            mkdir($path);
            file_put_contents($path . DIRECTORY_SEPARATOR . 'package.php', "<?php return ['id' => 'duplicate'];");
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Duplicate Content Configuration Package ID "duplicate".');

        iterator_to_array((new ContentConfigurationPackageDiscovery())->discover($this->root));
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}
