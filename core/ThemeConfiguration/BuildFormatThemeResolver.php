<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration;

use RuntimeException;

final class BuildFormatThemeResolver
{
    /** @param array<string, mixed> $packageConfiguration */
    public function resolve(array $packageConfiguration): bool
    {
        $build = $packageConfiguration['build'] ?? [];
        if (!is_array($build)) {
            throw new RuntimeException('Theme package field [build] must be an array.');
        }

        $formatTheme = array_key_exists('format_theme', $build) ? $build['format_theme'] : false;
        if (!is_bool($formatTheme)) {
            throw new RuntimeException('Theme package field [build.format_theme] must be bool.');
        }

        return $formatTheme;
    }
}
