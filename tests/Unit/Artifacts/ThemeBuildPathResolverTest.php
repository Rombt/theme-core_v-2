<?php

declare(strict_types=1);

namespace Tests\Unit\Artifacts;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Artifacts\ThemeBuildPathResolver;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;

final class ThemeBuildPathResolverTest extends TestCase
{
    public function testResolvesTheSameDirectoryConventionUsedByThemeBuild(): void
    {
        self::assertSame(
            'F:/wordpress/themes' . DIRECTORY_SEPARATOR . 'lusoria-classic',
            (new ThemeBuildPathResolver())->resolve(
                'F:/wordpress/themes',
                $this->package('lusoria', ['classic']),
            ),
        );
    }

    public function testSupportsTheConfiguredBlockArchitecture(): void
    {
        self::assertSame(
            'F:/wordpress/themes' . DIRECTORY_SEPARATOR . 'example-block',
            (new ThemeBuildPathResolver())->resolve(
                'F:/wordpress/themes',
                $this->package('example', ['block']),
            ),
        );
    }

    public function testRejectsAnEmptyOutputPath(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not be empty');

        (new ThemeBuildPathResolver())->resolve(
            ' ',
            $this->package('lusoria', ['classic']),
        );
    }

    /**
     * @param list<string> $architectures
     */
    private function package(string $id, array $architectures): ThemePackageInterface
    {
        return new class($id, $architectures) implements ThemePackageInterface {
            public function __construct(
                private readonly string $packageId,
                private readonly array $architectures,
            ) {
            }

            public function id(): PackageId
            {
                return new PackageId($this->packageId);
            }

            public function path(): string
            {
                return sys_get_temp_dir();
            }

            public function configuration(): array
            {
                return ['build' => ['architectures' => $this->architectures]];
            }
        };
    }
}
