<?php

declare(strict_types=1);

namespace Tests\Unit\Resources;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Resources\ComponentResourcePathResolver;
use Tests\Support\Filesystem\FilesystemLink;

final class ComponentResourcePathResolverTest extends TestCase
{
    private string $resourceRoot;
    private FilesystemLink $filesystemLink;

    protected function setUp(): void
    {
        $this->filesystemLink = new FilesystemLink();
        $this->resourceRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'theme-core-component-resources-'
            . bin2hex(random_bytes(5));

        mkdir($this->resourceRoot, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->filesystemLink->removeAll();
        $this->removeDirectory($this->resourceRoot);
    }

    public function testResolvesNestedAndLegacyResourceIdsForBothArchitectures(): void
    {
        $resolver = new ComponentResourcePathResolver();

        self::assertSame(
            $this->resourceRoot . DIRECTORY_SEPARATOR . 'components'
                . DIRECTORY_SEPARATOR . 'page' . DIRECTORY_SEPARATOR . 'full-width'
                . DIRECTORY_SEPARATOR . 'classic.php',
            $resolver->representation($this->resourceRoot, 'page/full-width', 'classic'),
        );

        self::assertSame(
            $this->resourceRoot . DIRECTORY_SEPARATOR . 'components'
                . DIRECTORY_SEPARATOR . 'page' . DIRECTORY_SEPARATOR . 'full-width'
                . DIRECTORY_SEPARATOR . 'block.html',
            $resolver->representation($this->resourceRoot, 'page/full-width', 'block'),
        );

        self::assertSame(
            $this->resourceRoot . DIRECTORY_SEPARATOR . 'components'
                . DIRECTORY_SEPARATOR . 'header' . DIRECTORY_SEPARATOR . 'classic.php',
            $resolver->representation($this->resourceRoot, 'header', 'classic'),
        );
    }

    public function testResolvesNestedNodeFunctionImplementations(): void
    {
        $resolver = new ComponentResourcePathResolver();

        self::assertSame(
            $this->resourceRoot . DIRECTORY_SEPARATOR . 'components'
                . DIRECTORY_SEPARATOR . 'navigation' . DIRECTORY_SEPARATOR . 'primary'
                . DIRECTORY_SEPARATOR . 'function.classic.php',
            $resolver->functionImplementation($this->resourceRoot, 'navigation/primary', 'classic'),
        );

        self::assertSame(
            $this->resourceRoot . DIRECTORY_SEPARATOR . 'components'
                . DIRECTORY_SEPARATOR . 'navigation' . DIRECTORY_SEPARATOR . 'primary'
                . DIRECTORY_SEPARATOR . 'function.block.html',
            $resolver->functionImplementation($this->resourceRoot, 'navigation/primary', 'block'),
        );
    }

    public function testRejectsInvalidAndTraversalResourceIds(): void
    {
        $resolver = new ComponentResourcePathResolver();

        foreach ([
            '',
            '../outside',
            'page/../../outside',
            '/absolute',
            'page//full-width',
            'page/',
            'page\\full-width',
            './page',
            'page/../full-width',
        ] as $resourceId) {
            try {
                $resolver->representation($this->resourceRoot, $resourceId, 'classic');
                self::fail(sprintf('Expected Resource ID "%s" to be rejected.', $resourceId));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRejectsSymlinkEscapingTheResourceRoot(): void
    {
        $components = $this->resourceRoot . DIRECTORY_SEPARATOR . 'components';
        $outside = $this->resourceRoot . '-outside';
        mkdir($components, 0777, true);
        mkdir($outside, 0777, true);

        $link = $components . DIRECTORY_SEPARATOR . 'external';
        if (!$this->filesystemLink->createDirectorySymlink($outside, $link)) {
            rmdir($outside);
            self::markTestSkipped(
                'Unable to create a directory symlink or junction in this environment. '
                . ($this->filesystemLink->lastFailure() ?? ''),
            );
        }

        try {
            (new ComponentResourcePathResolver())->representation(
                $this->resourceRoot,
                'external/resource',
                'classic',
            );
            self::fail('Expected an external symlink to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        } finally {
            // Remove the directory symlink while its target still exists.
            // Once the target is removed, is_dir($link) is false on Windows,
            // but unlink() still cannot remove a directory symlink.
            $this->filesystemLink->removeAll();

            rmdir($outside);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (new \FilesystemIterator($directory) as $item) {
            $path = $item->getPathname();

            // On Windows, directory symlinks must be removed with rmdir(),
            // not unlink(). Check links before traversing directories so
            // cleanup never follows a link outside the temporary root.
            if (is_link($path)) {
                if (is_dir($path)) {
                    rmdir($path);
                } else {
                    unlink($path);
                }

                continue;
            }

            if (is_dir($path)) {
                $this->removeDirectory($path);
                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }
}
