<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\ComponentLibrary;

use RuntimeException;

final readonly class ComponentLibraryPreviewResourceResolver
{
    /**
     * @param list<ResourceReference> $resources
     * @return list<string>
     */
    public function resolve(string $libraryRoot, string $blockRoot, array $resources): array
    {
        $root = realpath($libraryRoot);
        $block = realpath($blockRoot);
        if ($root === false || $block === false || !$this->isWithin($block, $root)) {
            throw new RuntimeException('Preview Block root is outside its Component Library.');
        }

        $resolved = [];
        foreach ($resources as $resource) {
            if (!$resource instanceof ResourceReference) {
                throw new RuntimeException('Preview resource reference is invalid.');
            }

            $candidate = $root . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $resource->value);
            $path = realpath($candidate);
            if ($path === false || !$this->isWithin($path, $root)) {
                throw new RuntimeException(sprintf(
                    'Preview resource "%s" is missing or resolves outside its Component Library.',
                    $resource->value,
                ));
            }
            if (!$this->isWithin($path, $block) && !$this->isWithin($block, $path)) {
                throw new RuntimeException(sprintf(
                    'Preview resource "%s" is not associated with the selected Block.',
                    $resource->value,
                ));
            }
            $resolved[] = $path;
        }

        return $resolved;
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');
        if (DIRECTORY_SEPARATOR === '\\\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
