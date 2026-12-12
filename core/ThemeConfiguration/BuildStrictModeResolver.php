<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration;

use RuntimeException;

/**
 * Resolves the package-owned strict build setting for artifact materializers.
 */
final class BuildStrictModeResolver
{
    public function resolve(string $packagePath): bool
    {
        $packageFile = rtrim($packagePath, '/\\')
            . DIRECTORY_SEPARATOR
            . 'package.php';

        if (!is_file($packageFile)) {
            return true;
        }

        $configuration = require $packageFile;
        if (!is_array($configuration)) {
            throw new RuntimeException('Theme package configuration must return an array.');
        }

        $build = $configuration['build'] ?? [];
        if (!is_array($build)) {
            throw new RuntimeException('Theme package field [build] must be an array.');
        }

        $strict = $build['strict'] ?? true;
        if (!is_bool($strict)) {
            throw new RuntimeException('Theme package field [build.strict] must be bool.');
        }

        return $strict;
    }
}
