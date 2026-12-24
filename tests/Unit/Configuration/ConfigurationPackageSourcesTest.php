<?php

declare(strict_types=1);

namespace Tests\Unit\Configuration;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Configuration\Configuration;
use Rombt\ThemeCore\Configuration\ConfigurationPackageSources;
use RuntimeException;

final class ConfigurationPackageSourcesTest extends TestCase
{
    public function testUsesFixtureRootsByDefaultInPhpUnit(): void
    {
        $sources = ConfigurationPackageSources::from(new Configuration([
            'testing' => ['package_sources' => []],
        ]));

        $root = dirname(__DIR__, 3);
        $fixturePath = static fn (string $path): string => $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\\\'], DIRECTORY_SEPARATOR, $path);
        self::assertSame(realpath($root . '/config/themes'), $sources->themePackagesPath());
        self::assertSame('tc2-test', $sources->themePackageId());
        self::assertSame(realpath($root . '/config/content'), $sources->contentPackagesPath());
        self::assertSame(realpath($root . '/config/provisioning'), $sources->provisioningPackagesPath());
    }

    public function testAllowsIndependentSourceOverrides(): void
    {
        $root = dirname(__DIR__, 3);
        $fixturePath = static fn (string $path): string => $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\\\'], DIRECTORY_SEPARATOR, $path);
        $sources = ConfigurationPackageSources::from(new Configuration([
            'testing' => [
                'package_sources' => [
                    'theme' => ['packages_path' => $root . '/config/themes', 'package' => 'tc2-test'],
                    'provisioning' => ['packages_path' => $root . '/config/provisioning'],
                ],
            ],
        ]));

        self::assertSame($root . '/config/themes', $sources->themePackagesPath());
        self::assertSame($fixturePath('config/content'), $sources->contentPackagesPath());
        self::assertSame($root . '/config/provisioning', $sources->provisioningPackagesPath());
    }

    public function testDoesNotFallBackWhenAnExplicitPathIsInvalid(): void
    {
        $sources = ConfigurationPackageSources::from(new Configuration([
            'testing' => [
                'package_sources' => [
                    'content' => ['packages_path' => '/path/that/does/not/exist'],
                ],
            ],
        ]));

        $this->expectException(RuntimeException::class);
        $sources->contentPackagesPath();
    }
}
