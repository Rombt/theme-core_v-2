<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Objects;

use RuntimeException;

final readonly class DemoContentLoader
{
    /**
     * Loads direct PHP files from demo-content/. The directory is optional.
     *
     * @return array<string, mixed>
     */
    public function load(string $packagePath): array
    {
        $packageRoot = realpath($packagePath);
        if ($packageRoot === false || !is_dir($packageRoot)) {
            throw new RuntimeException(sprintf('Content package directory "%s" cannot be resolved.', $packagePath));
        }

        $directory = $packageRoot . DIRECTORY_SEPARATOR . 'demo-content';
        if (!is_dir($directory)) {
            if (is_link($directory)) {
                throw new RuntimeException('Demo Content directory is a symbolic link that cannot be resolved.');
            }
            return [];
        }

        $demoRoot = realpath($directory);
        if ($demoRoot === false || $demoRoot === $packageRoot || !$this->isWithin($demoRoot, $packageRoot)) {
            throw new RuntimeException('Demo Content directory resolves outside the Content Configuration Package.');
        }

        $objects = [];
        foreach (scandir($demoRoot) ?: [] as $filename) {
            if ($filename === '.' || $filename === '..' || pathinfo($filename, PATHINFO_EXTENSION) !== 'php') {
                continue;
            }

            $objectId = pathinfo($filename, PATHINFO_FILENAME);
            if (preg_match('/\A[a-z][a-z0-9_-]*\z/', $objectId) !== 1) {
                throw new RuntimeException(sprintf('Demo Content filename "%s" does not contain a valid object_id.', $filename));
            }

            $candidate = $demoRoot . DIRECTORY_SEPARATOR . $filename;
            $file = realpath($candidate);
            if ($file === false || !is_file($file) || !$this->isWithin($file, $demoRoot) || !is_readable($file)) {
                throw new RuntimeException(sprintf('Demo Content file "%s" is missing, unreadable or outside demo-content/.', $filename));
            }

            $data = require $file;
            if (!is_array($data)) {
                throw new RuntimeException(sprintf('Demo Content file "%s" must return an array containing one Content Object.', $filename));
            }

            if (($data['object_id'] ?? null) !== $objectId) {
                throw new RuntimeException(sprintf(
                    'Demo Content filename "%s" must match its object_id "%s".',
                    $filename,
                    is_scalar($data['object_id'] ?? null) ? (string) $data['object_id'] : 'undefined',
                ));
            }

            $objects[$objectId] = $data;
        }

        ksort($objects);

        return $objects;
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
