<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Resources;

/**
 * Resolves architecture-specific files inside an Asset resource directory.
 *
 * All Asset files, including Function Requirement implementations, use this
 * path composition:
 *
 * resource package / Resource.path / architecture / file path.
 */
final readonly class AssetResourcePathResolver
{
    public function resolve(
        string $resourcePackage,
        string $resourcePath,
        string $architecture,
        string $filePath,
    ): string {
        $path = rtrim($resourcePackage, '/\\');

        foreach ([$resourcePath, $architecture, $filePath] as $segment) {
            $path .= DIRECTORY_SEPARATOR . str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                trim($segment, '/\\'),
            );
        }

        return $path;
    }
}
