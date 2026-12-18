<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Objects;

use RuntimeException;

final readonly class FormattedContentResourceResolver
{
    /**
     * Returns the canonical file path, or null when the file is unavailable.
     * A path resolving outside the package resource root is always rejected.
     */
    public function resolve(string $resourceRoot, string $relativePath): ?string
    {
        $root = realpath($resourceRoot);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Content resource root cannot be resolved.');
        }

        $segments = explode('/', $relativePath);
        $current = $root;

        foreach ($segments as $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            $resolvedSegment = realpath($current);

            if ($resolvedSegment === false) {
                if (is_link($current)) {
                    throw new RuntimeException(sprintf(
                        'Formatted content resource "%s" contains a symbolic link that cannot be resolved safely.',
                        $relativePath,
                    ));
                }
                break;
            }

            if (!$this->isWithin($resolvedSegment, $root)) {
                throw new RuntimeException(sprintf(
                    'Formatted content resource "%s" resolves outside the Content Configuration Package resource root.',
                    $relativePath,
                ));
            }

            $current = $resolvedSegment;
        }

        $candidate = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $resolved = realpath($candidate);

        if ($resolved === false) {
            return null;
        }

        if (!$this->isWithin($resolved, $root)) {
            throw new RuntimeException(sprintf(
                'Formatted content resource "%s" resolves outside the Content Configuration Package resource root.',
                $relativePath,
            ));
        }

        if (!is_file($resolved) || !is_readable($resolved)) {
            return null;
        }

        return $resolved;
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
