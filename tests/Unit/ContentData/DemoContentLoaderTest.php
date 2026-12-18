<?php

declare(strict_types=1);

namespace Tests\Unit\ContentData;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Objects\DemoContentLoader;
use RuntimeException;

final class DemoContentLoaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demo-content-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testMissingDemoContentDirectoryIsAllowed(): void
    {
        self::assertSame([], (new DemoContentLoader())->load($this->root));
    }

    public function testLoadsOneObjectFromEachPhpFileInStableOrder(): void
    {
        $directory = $this->root . DIRECTORY_SEPARATOR . 'demo-content';
        mkdir($directory);
        file_put_contents($directory . DIRECTORY_SEPARATOR . 'zeta.php', "<?php return ['object_id' => 'zeta'];");
        file_put_contents($directory . DIRECTORY_SEPARATOR . 'alpha.php', "<?php return ['object_id' => 'alpha'];");
        file_put_contents($directory . DIRECTORY_SEPARATOR . 'notes.txt', 'ignored');

        $objects = (new DemoContentLoader())->load($this->root);

        self::assertSame(['alpha', 'zeta'], array_keys($objects));
    }

    public function testRejectsFilenameThatDoesNotMatchObjectId(): void
    {
        $directory = $this->root . DIRECTORY_SEPARATOR . 'demo-content';
        mkdir($directory);
        file_put_contents($directory . DIRECTORY_SEPARATOR . 'home.php', "<?php return ['object_id' => 'landing'];");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must match its object_id');

        (new DemoContentLoader())->load($this->root);
    }

    public function testRejectsPhpFileThatDoesNotReturnAnArray(): void
    {
        $directory = $this->root . DIRECTORY_SEPARATOR . 'demo-content';
        mkdir($directory);
        file_put_contents($directory . DIRECTORY_SEPARATOR . 'home.php', "<?php return 'invalid';");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must return an array');

        (new DemoContentLoader())->load($this->root);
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
