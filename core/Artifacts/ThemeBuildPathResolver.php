<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;
use Rombt\ThemeCore\ThemeConfiguration\ThemeArchitecture;

/**
 * Resolves the generated theme directory shared by the build writer and
 * Development Content Sync declaration export.
 */
final readonly class ThemeBuildPathResolver
{
    public function resolve(string $outputPath, ThemePackageInterface $package): string
    {
        if (trim($outputPath) === '') {
            throw new InvalidArgumentException('Theme build output path must not be empty.');
        }

        $architecture = ThemeArchitecture::fromPackage($package)->value;

        return rtrim($outputPath, '/\\')
            . DIRECTORY_SEPARATOR
            . $package->id()->value()
            . '-'
            . $architecture;
    }
}
