<?php

declare(strict_types=1);

namespace Tests\\Unit\\ComponentLibrary;

use PHPUnit\\Framework\\TestCase;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewRequest;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewResourceResolver;
use Rombt\\ThemeCore\\ComponentLibrary\\ResourceReference;

final class ComponentLibraryPreviewTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/theme-core-preview-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/category/block/resources', 0777, true);
        file_put_contents($this->root . '/category/block/resources/preview.php', '<?php echo "preview";');
        mkdir($this->root . '/shared', 0777, true);
        file_put_contents($this->root . '/shared/style.css', 'body{}');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
        parent::tearDown();
    }

    public function testRequestAcceptsCompositeLogicalIdentity(): void
    {
        $request = new ComponentLibraryPreviewRequest('lusoria', 'headers', 'header-classic');

        self::assertSame('lusoria', $request->packageId);
        self::assertSame('headers', $request->libraryId);
        self::assertSame('header-classic', $request->blockId);
    }

    public function testRequestRejectsFilesystemLikeIdentifiers(): void
    {
        $this->expectException(\\InvalidArgumentException::class);

        new ComponentLibraryPreviewRequest('../package', 'headers', 'header-classic');
    }

    public function testResourceResolverAllowsBlockAndSharedLibraryResources(): void
    {
        $resolver = new ComponentLibraryPreviewResourceResolver();
        $result = $resolver->resolve(
            $this->root,
            $this->root . '/category/block',
            [
                ResourceReference::fromString('category/block/resources/preview.php'),
                ResourceReference::fromString('shared/style.css'),
            ],
        );

        self::assertSame([
            realpath($this->root . '/category/block/resources/preview.php'),
            realpath($this->root . '/shared/style.css'),
        ], $result);
    }

    public function testResourceResolverRejectsSymlinkOutsideLibrary(): void
    {
        $outside = sys_get_temp_dir() . '/theme-core-preview-outside-' . bin2hex(random_bytes(8));
        mkdir($outside);
        $outsideFile = $outside . '/outside.php';
        file_put_contents($outsideFile, '<?php echo "outside";');
        $link = $this->root . '/shared/outside.php';

        if (!@symlink($outsideFile, $link)) {
            $this->removeDirectory($outside);
            self::markTestSkipped('Symlink creation is unavailable in this environment.');
        }

        try {
            $this->expectException(\\RuntimeException::class);
            (new ComponentLibraryPreviewResourceResolver())->resolve(
                $this->root,
                $this->root . '/category/block',
                [ResourceReference::fromString('shared/outside.php')],
            );
        } finally {
            @unlink($link);
            $this->removeDirectory($outside);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
