<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\DevelopmentSync;

use RuntimeException;

/**
 * Validates theme-relative Page Template files before they enter a sync declaration.
 *
 * Symbolic links are rejected to keep the resolved file strictly inside the
 * generated theme directory and to avoid platform-dependent path escapes.
 */
final readonly class ThemePageTemplateFileValidator
{
    public function assertExists(string $themeRoot, string $relativePath): void
    {
        if (
            $relativePath === ''
            || trim($relativePath) !== $relativePath
            || str_contains($relativePath, "\0")
            || str_contains($relativePath, '\\')
            || preg_match('~^(?:[A-Za-z]:|/)~', $relativePath) === 1
        ) {
            throw new RuntimeException(sprintf('Page Template path "%s" must be a clean theme-relative path.', $relativePath));
        }

        $segments = explode('/', $relativePath);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException(sprintf('Page Template path "%s" contains an invalid path segment.', $relativePath));
            }
        }

        if (strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)) !== 'php') {
            throw new RuntimeException(sprintf('Page Template path "%s" must reference a PHP file.', $relativePath));
        }

        $canonicalRoot = realpath($themeRoot);
        if ($canonicalRoot === false || !is_dir($canonicalRoot)) {
            throw new RuntimeException(sprintf('Generated theme directory "%s" does not exist or is not a directory.', $themeRoot));
        }

        $candidate = $canonicalRoot;
        $lastIndex = count($segments) - 1;
        foreach ($segments as $index => $segment) {
            $candidate .= DIRECTORY_SEPARATOR . $segment;

            if (is_link($candidate)) {
                throw new RuntimeException(sprintf('Page Template path "%s" traverses a symbolic link.', $relativePath));
            }

            if ($index < $lastIndex && !is_dir($candidate)) {
                throw new RuntimeException(sprintf('Page Template directory in path "%s" does not exist.', $relativePath));
            }
        }

        $canonicalFile = realpath($candidate);
        if ($canonicalFile === false || !is_file($canonicalFile)) {
            throw new RuntimeException(sprintf('Page Template file "%s" does not exist in generated theme directory "%s".', $relativePath, $canonicalRoot));
        }

        $rootPrefix = rtrim($canonicalRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $comparisonRoot = DIRECTORY_SEPARATOR === '\\' ? strtolower($rootPrefix) : $rootPrefix;
        $comparisonFile = DIRECTORY_SEPARATOR === '\\' ? strtolower($canonicalFile) : $canonicalFile;
        if (!str_starts_with($comparisonFile, $comparisonRoot)) {
            throw new RuntimeException(sprintf('Page Template path "%s" resolves outside the Theme Package root.', $relativePath));
        }
    }
}
