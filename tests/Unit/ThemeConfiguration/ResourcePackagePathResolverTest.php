<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeConfiguration\ResourcePackagePathResolver;

final class ResourcePackagePathResolverTest extends TestCase
{
    public function testResolvesRelativeResourcePackageAgainstSelectedPackagePath(): void
    {
        $packagePath = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'theme-packages'
            . DIRECTORY_SEPARATOR
            . 'lusoria';

        self::assertSame(
            $packagePath . DIRECTORY_SEPARATOR . 'resources',
            (new ResourcePackagePathResolver())->resolve($packagePath, 'resources'),
        );
    }

    public function testPreservesAbsoluteUnixAndWindowsResourcePackagePaths(): void
    {
        $resolver = new ResourcePackagePathResolver();

        self::assertSame(
            '/srv/theme-packages/lusoria/resources',
            $resolver->resolve('/unused/package', '/srv/theme-packages/lusoria/resources'),
        );
        self::assertSame(
            'D:/projects/lusoria/resources',
            $resolver->resolve('D:/unused/package', 'D:/projects/lusoria/resources'),
        );
    }

    public function testDoesNotRequireResourceDirectoryToExistDuringPathResolution(): void
    {
        $packagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'not-created-package';

        self::assertSame(
            $packagePath . DIRECTORY_SEPARATOR . 'missing-resources',
            (new ResourcePackagePathResolver())->resolve($packagePath, 'missing-resources'),
        );
    }

    public function testRejectsAnEmptyResourcePackagePath(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ResourcePackagePathResolver())->resolve('/package', '  ');
    }
}
