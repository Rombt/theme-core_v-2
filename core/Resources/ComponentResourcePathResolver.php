<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Resources;

use InvalidArgumentException;

final readonly class ComponentResourcePathResolver
{
    public function representation(
        string $resourceRoot,
        string $resourceId,
        string $architecture,
    ): string {
        $filename = match ($architecture) {
            'classic' => 'classic.php',
            'block' => 'block.html',
            default => throw new InvalidArgumentException(
                sprintf('Unsupported component architecture "%s".', $architecture),
            ),
        };

        return $this->resolve($resourceRoot, $resourceId, $filename);
    }

    public function functionImplementation(
        string $resourceRoot,
        string $resourceId,
        string $architecture,
    ): string {
        $filename = match ($architecture) {
            'classic' => 'function.classic.php',
            'block' => 'function.block.html',
            default => throw new InvalidArgumentException(
                sprintf('Unsupported component architecture "%s".', $architecture),
            ),
        };

        return $this->resolve($resourceRoot, $resourceId, $filename);
    }

    public static function validateResourceId(string $resourceId): void
    {
        if ($resourceId === '' || str_contains($resourceId, '\\')) {
            throw new InvalidArgumentException('Component Resource ID must be a non-empty slash-separated relative identifier.');
        }

        foreach (explode('/', $resourceId) as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
                || preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\z/', $segment) !== 1
            ) {
                throw new InvalidArgumentException(
                    sprintf('Invalid component Resource ID "%s".', $resourceId),
                );
            }
        }
    }

    private function resolve(
        string $resourceRoot,
        string $resourceId,
        string $filename,
    ): string {
        self::validateResourceId($resourceId);

        if ($resourceRoot === '') {
            throw new InvalidArgumentException('Component Resource root must not be empty.');
        }

        $segments = [
            'components',
            ...explode('/', $resourceId),
            $filename,
        ];

        $path = rtrim($resourceRoot, '/\\');
        foreach ($segments as $segment) {
            $path .= DIRECTORY_SEPARATOR . $segment;
        }

        $this->assertWithinResourceRoot($resourceRoot, $segments);

        return $path;
    }

    /**
     * Existing symlinks below the resource root must not redirect a Resource
     * representation outside the configured package resource directory.
     *
     * @param list<string> $segments
     */
    private function assertWithinResourceRoot(
        string $resourceRoot,
        array $segments,
    ): void {
        $root = realpath($resourceRoot);

        if ($root === false) {
            return;
        }

        $current = $root;

        foreach ($segments as $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            $resolved = realpath($current);

            if ($resolved !== false && !$this->isWithin($resolved, $root)) {
                throw new InvalidArgumentException(
                    'Component Resource path resolves outside the configured resource root.',
                );
            }
        }
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');

        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root
            || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
