<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning\DevelopmentSync;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Rombt\ThemeCore\ContentData\Objects\MediaResourceResolver;

final class MediaResourceResolverTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tc2-media-resolver-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/resources/media', 0777, true);
        file_put_contents($this->root . '/resources/media/hero.png', 'fixture');
    }

    protected function tearDown(): void
    {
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

        if (!@symlink($outside, $link)) {
            unlink($outside);
            self::markTestSkipped('The current platform does not allow creating symbolic links.');
        }

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('symbolic link');
            (new MediaResourceResolver())->resolve($this->root, 'resources/media/external.png');
        } finally {
            if (is_link($link)) {
                unlink($link);
            }
            if (is_file($outside)) {
                unlink($outside);
            }
        }
    }

}
