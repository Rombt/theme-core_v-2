<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Objects;

use RuntimeException;

/**
 * Resolves a Media Object file inside its owning Content Configuration Package.
 */
final readonly class MediaResourceResolver
{
    public function resolve(string $packageRoot, string $relativePath): string
    {
        if (
            $relativePath === ''
            || str_contains($relativePath, '\\')
            || preg_match('/\A(?:\/|[a-zA-Z]:)/', $relativePath) === 1
            || preg_match('/[\x00-\x1f\x7f]/', $relativePath) === 1
        ) {
            throw new RuntimeException('Media file path must be a safe package-relative POSIX path.');
        }

        $segments = explode('/', $relativePath);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException(sprintf('Media file path "%s" contains an unsafe path segment.', $relativePath));
            }
        }

        $root = realpath($packageRoot);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Content Configuration Package root cannot be resolved.');
        }

        $current = $root;
        foreach ($segments as $segment) {
            $candidate = $current . DIRECTORY_SEPARATOR . $segment;
            if (is_link($candidate)) {
                throw new RuntimeException(sprintf('Media file "%s" contains a symbolic link.', $relativePath));
            }

            $resolved = realpath($candidate);
            if ($resolved === false) {
                throw new RuntimeException(sprintf('Media file "%s" does not exist.', $relativePath));
            }
            if (!$this->isWithin($resolved, $root)) {
                throw new RuntimeException(sprintf('Media file "%s" resolves outside its Content Configuration Package.', $relativePath));
            }
            $current = $resolved;
        }

        if (!is_file($current) || !is_readable($current)) {
            throw new RuntimeException(sprintf('Media file "%s" is not a readable regular file.', $relativePath));
        }

        return $current;
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');

        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
