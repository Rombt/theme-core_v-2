<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Configuration;

use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Configuration\Exception\PackageSourceException;

final readonly class ConfigurationPackageSources
{
    private const FIXTURES = [
        'theme' => 'config/themes',
        'content' => 'config/content',
        'provisioning' => 'config/provisioning',
    ];

    /** @param array<string, mixed> $configuration */
    private function __construct(
        private array $configuration,
        private string $projectRoot,
        private bool $testing,
        private string $mode,
    ) {}

    public static function from(ConfigurationInterface $configuration, ?string $mode = null): self
    {
        $testing = defined('THEME_CORE_TESTING') && THEME_CORE_TESTING === true;
        $configuredMode = $mode
            ?? (defined('THEME_CORE_TEST_MODE') ? THEME_CORE_TEST_MODE : (getenv('THEME_CORE_TEST_MODE') ?: 'isolated'));
        $configuredMode = is_string($configuredMode) ? strtolower(trim($configuredMode)) : '';

        if ($testing && !in_array($configuredMode, ['isolated', 'integration'], true)) {
            throw new PackageSourceException(sprintf(
                'Unsupported Theme Core test mode "%s". Expected "isolated" or "integration".',
                $configuredMode,
            ));
        }

        return new self(
            $configuration->all(),
            dirname(__DIR__, 2),
            $testing,
            $testing ? $configuredMode : 'application',
        );
    }

    public function isTesting(): bool
    {
        return $this->testing;
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function themePackagesPath(): string
    {
        return $this->path('theme');
    }

    public function themePackageId(): string
    {
        if (!$this->testing) {
            return $this->nonEmptyString($this->value('theme.package'), 'theme.package');
        }

        if ($this->mode === 'integration') {
            $override = $this->testingValue('theme', 'package');
            if ($override !== null) {
                return $this->nonEmptyString($override, 'testing.package_sources.theme.package');
            }

            if ($this->mode === 'integration' && $this->testingValue('theme', 'packages_path') !== null) {
                return $this->nonEmptyString($this->value('theme.package'), 'theme.package');
            }
        }

        return 'tc2-test';
    }

    public function contentPackagesPath(): string
    {
        return $this->path('content');
    }

    public function provisioningPackagesPath(): string
    {
        return $this->path('provisioning');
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

    /**
     * @return array{path: string, kind: string, mode: string}
     */
    public function sourceDetails(string $type): array
    {
        if (!array_key_exists($type, self::FIXTURES)) {
            throw new PackageSourceException(sprintf('Unknown package source type "%s".', $type));
        }

        return [
            'path' => $this->path($type),
            'kind' => $this->sourceKind($type),
            'mode' => $this->mode,
        ];
    }

    /**
     * @return array<string, array{path: string, kind: string, mode: string}>
     */
    public function selectedSourceDetails(): array
    {
        $details = [];
        foreach (array_keys(self::FIXTURES) as $type) {
            $details[$type] = $this->sourceDetails($type);
        }

        return $details;
    }

    private function path(string $type): string
    {
        $fixture = self::FIXTURES[$type];
        $legacyKey = $type . '.packages_path';

        if (!$this->testing) {
            $value = $this->value($legacyKey);
        } elseif ($this->mode === 'isolated') {
            $value = $fixture;
        } else {
            $override = $this->testingValue($type, 'packages_path');
            $value = $override !== null ? $override : $fixture;
        }

        $path = $this->nonEmptyString($value, $legacyKey);
        if (!str_starts_with($path, DIRECTORY_SEPARATOR) && preg_match('~^[A-Za-z]:[\\\\/]~', $path) !== 1) {
            $path = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        }

        $path = rtrim($path, DIRECTORY_SEPARATOR);
        if (!is_dir($path)) {
            throw new PackageSourceException(sprintf(
                'Configured %s package source directory "%s" does not exist or is not accessible.',
                $type,
                $path,
            ));
        }

        return realpath($path) ?: $path;
    }

    private function sourceKind(string $type): string
    {
        if (!$this->testing) {
            return 'application';
        }
        if ($this->mode === 'isolated') {
            return 'fixture';
        }

        return $this->testingValue($type, 'packages_path') !== null ? 'explicit' : 'fixture';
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
            throw new PackageSourceException(sprintf(
                'Configuration field [%s] must be a non-empty string.',
                $key,
            ));
        }

        return $value;
    }
}
