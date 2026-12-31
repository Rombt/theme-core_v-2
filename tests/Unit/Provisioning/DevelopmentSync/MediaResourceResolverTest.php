<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning\DevelopmentSync;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Rombt\ThemeCore\ContentData\Objects\MediaResourceResolver;
use Tests\Support\Filesystem\FilesystemLink;

final class MediaResourceResolverTest extends TestCase
{
    private string $root;
    private FilesystemLink $filesystemLink;

    protected function setUp(): void
    {
        $this->filesystemLink = new FilesystemLink();
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tc2-media-resolver-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/resources/media', 0777, true);
        file_put_contents($this->root . '/resources/media/hero.png', 'fixture');
    }

    protected function tearDown(): void
    {
        $this->filesystemLink->removeAll();

        // Defensive cleanup for a link that the helper could not register
        // after the operating system created it but verification failed.
        @unlink($this->root . '/resources/media/external.png');

        unlink($this->root . '/resources/media/hero.png');
        rmdir($this->root . '/resources/media');
        rmdir($this->root . '/resources');
        rmdir($this->root);
    }

    public function testResolvesPackageRelativeFile(): void
    {
        self::assertSame(
            realpath($this->root . '/resources/media/hero.png'),
            (new MediaResourceResolver())->resolve($this->root, 'resources/media/hero.png'),
        );
    }

    public function testRejectsTraversalOutsidePackage(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unsafe path segment');
        (new MediaResourceResolver())->resolve($this->root, '../outside.png');
    }
    public function testRejectsSymbolicLinkInsidePackagePointingOutside(): void
    {
        $outside = $this->root . '-outside.png';
        $link = $this->root . '/resources/media/external.png';
        file_put_contents($outside, 'outside');

        if (!$this->filesystemLink->createFileSymlink($outside, $link)) {
            unlink($outside);
            self::markTestSkipped(
                'Unable to create a file symlink in this environment. '
                . ($this->filesystemLink->lastFailure() ?? ''),
            );
        }

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('symbolic link');
            (new MediaResourceResolver())->resolve($this->root, 'resources/media/external.png');
        } finally {
            $this->filesystemLink->removeAll();
            if (is_file($outside)) {
                unlink($outside);
            }
        }
    }

}
