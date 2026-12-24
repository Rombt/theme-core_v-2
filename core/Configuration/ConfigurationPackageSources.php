<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Configuration;

use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use RuntimeException;

final readonly class ConfigurationPackageSources
{
    /** @param array<string, mixed> $configuration */
    private function __construct(
        private array $configuration,
        private string $projectRoot,
        private bool $testing,
    ) {}

    public static function from(ConfigurationInterface $configuration): self
    {
        return new self(
            $configuration->all(),
            dirname(__DIR__, 2),
            defined('THEME_CORE_TESTING') && THEME_CORE_TESTING === true,
        );
    }

    public function isTesting(): bool
    {
        return $this->testing;
    }

    public function themePackagesPath(): string
    {
        return $this->path('theme', 'packages_path', 'theme.packages_path', 'config/themes');
    }

    public function themePackageId(): string
    {
        $value = $this->testingValue('theme', 'package');
        if ($value !== null) {
            return $this->nonEmptyString($value, 'testing.package_sources.theme.package');
        }

        return $this->usesTestingSources() ? 'tc2-test' : $this->nonEmptyString($this->value('theme.package'), 'theme.package');
    }

    public function contentPackagesPath(): string
    {
        return $this->path('content', 'packages_path', 'content.packages_path', 'config/content');
    }

    public function provisioningPackagesPath(): string
    {
        return $this->path('provisioning', 'packages_path', 'provisioning.packages_path', 'config/provisioning');
    }

    /** @return array<string, string> */
    public function selectedSources(): array
    {
        return [
            'theme' => $this->themePackagesPath(),
            'content' => $this->contentPackagesPath(),
            'provisioning' => $this->provisioningPackagesPath(),
        ];
    }

    private function path(string $type, string $field, string $legacyKey, string $fixture): string
    {
        $value = $this->testingValue($type, $field);
        if ($value === null) {
            $value = $this->usesTestingSources() ? $fixture : $this->value($legacyKey);
        }

        $path = $this->nonEmptyString($value, $legacyKey);
        if (!str_starts_with($path, DIRECTORY_SEPARATOR) && preg_match('/^[A-Za-z]:[\\\\\/]/', $path) !== 1) {
            $path = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        }

        $path = rtrim($path, DIRECTORY_SEPARATOR);
        if (!is_dir($path)) {
            throw new RuntimeException(sprintf(
                'Configured %s package source directory "%s" does not exist or is not accessible.',
                $type,
                $path,
            ));
        }

        return $path;
    }

    private function usesTestingSources(): bool
    {
        return $this->testing && isset($this->configuration['testing']['package_sources']);
    }

    private function testingValue(string $type, string $field): mixed
    {
        $sources = $this->configuration['testing']['package_sources'] ?? null;
        if (!is_array($sources) || !isset($sources[$type]) || !is_array($sources[$type])) {
            return null;
        }

        return array_key_exists($field, $sources[$type]) ? $sources[$type][$field] : null;
    }

    private function value(string $key): mixed
    {
        $value = $this->configuration;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    private function nonEmptyString(mixed $value, string $key): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new RuntimeException(sprintf('Configuration field [%s] must be a non-empty string.', $key));
        }
        return $value;
    }
}
