<?php
declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources;

use RuntimeException;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainValidatorInterface;

final readonly class StaticResourcesValidator implements DomainValidatorInterface
{
    public function validate(ConfigurationDomain $domain): void
    {
        $configuration = $domain->configuration();
        if (!$configuration instanceof StaticResourcesConfiguration) {
            throw new RuntimeException(sprintf('Expected %s, got %s.', StaticResourcesConfiguration::class, $configuration::class));
        }

        $ids = [];
        $destinations = [];
        foreach ($configuration->resources() as $resource) {
            $id = $resource->id();
            if ($id === '' || isset($ids[$id])) {
                throw new RuntimeException(sprintf('Static resource ID must be non-empty and unique; got "%s".', $id));
            }
            $ids[$id] = true;
            $this->assertRelativePath($resource->resource(), sprintf('resource path for "%s"', $id));
            if ($resource->files() === []) {
                throw new RuntimeException(sprintf('Static resource "%s" must contain at least one file.', $id));
            }
            foreach ($resource->files() as $file) {
                $this->assertRelativePath($file->source(), sprintf('source path for "%s"', $id));
                $this->assertRelativePath($file->destination(), sprintf('destination path for "%s"', $id));
                $key = strtolower($file->destination());
                if (isset($destinations[$key])) {
                    throw new RuntimeException(sprintf('Duplicate static resource destination "%s" (resources "%s" and "%s").', $file->destination(), $destinations[$key], $id));
                }
                $destinations[$key] = $id;
            }
        }
    }

    private function assertRelativePath(string $path, string $label): void
    {
        $segments = explode('/', $path);
        if ($path === '' || trim($path) !== $path || str_contains($path, "\0")
            || str_contains($path, '\\') || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:/', $path) === 1
            || in_array('', $segments, true) || in_array('.', $segments, true)
            || in_array('..', $segments, true)) {
            throw new RuntimeException(sprintf('Invalid %s: "%s". Expected a relative POSIX path without traversal segments.', $label, $path));
        }
    }
}
