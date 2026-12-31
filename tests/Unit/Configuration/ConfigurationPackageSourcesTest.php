<?php

declare(strict_types=1);

namespace Tests\Unit\Configuration;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Configuration\Configuration;
use Rombt\ThemeCore\Configuration\ConfigurationPackageSources;
use Rombt\ThemeCore\Configuration\Exception\PackageSourceException;

final class ConfigurationPackageSourcesTest extends TestCase
{
    public function testUsesFixtureRootsByDefaultInIsolatedPhpUnitMode(): void
    {
        $sources = ConfigurationPackageSources::from(new Configuration([]));

        $root = dirname(__DIR__, 3);
        self::assertSame(realpath($root . '/tests/Fixtures/config/themes'), $sources->themePackagesPath());
        self::assertSame('tc2-test-fixture', $sources->themePackageId());
        self::assertSame(realpath($root . '/config/content'), $sources->contentPackagesPath());
        self::assertSame(realpath($root . '/config/provisioning'), $sources->provisioningPackagesPath());
        self::assertSame('isolated', $sources->mode());
    }

    public function testIsolatedModeIgnoresAllExternalSourceOverrides(): void
    {
        $root = dirname(__DIR__, 3);
        $sources = ConfigurationPackageSources::from(new Configuration([
            'theme' => ['package' => 'real-theme'],
            'testing' => [
                'package_sources' => [
                    'theme' => ['packages_path' => sys_get_temp_dir(), 'package' => 'real-theme'],
                    'content' => ['packages_path' => sys_get_temp_dir()],
                    'provisioning' => ['packages_path' => sys_get_temp_dir()],
                ],
            ],
        ]), 'isolated');

        self::assertSame(realpath($root . '/tests/Fixtures/config/themes'), $sources->themePackagesPath());
        self::assertSame('tc2-test-fixture', $sources->themePackageId());
        self::assertSame(realpath($root . '/config/content'), $sources->contentPackagesPath());
        self::assertSame(realpath($root . '/config/provisioning'), $sources->provisioningPackagesPath());
    }

    public function testAllowsIndependentSourceOverridesInIntegrationMode(): void
    {
        $root = dirname(__DIR__, 3);
        $sources = ConfigurationPackageSources::from(new Configuration([
            'theme' => ['package' => 'real-theme'],
            'testing' => [
                'package_sources' => [
                    'theme' => ['packages_path' => $root . '/config/themes'],
                    'provisioning' => ['packages_path' => $root . '/config/provisioning'],
                ],
            ],
        ]), 'integration');

        self::assertSame(realpath($root . '/config/themes'), $sources->themePackagesPath());
        self::assertSame('real-theme', $sources->themePackageId());
        self::assertSame(realpath($root . '/config/content'), $sources->contentPackagesPath());
        self::assertSame(realpath($root . '/config/provisioning'), $sources->provisioningPackagesPath());
    }

    public function testSupportsAllEightIndependentSourceCombinations(): void
    {
        $root = dirname(__DIR__, 3);
        $fixturePaths = [
            'theme' => 'tests/Fixtures/config/themes',
            'content' => 'config/content',
            'provisioning' => 'config/provisioning',
        ];
        $tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tc2-package-source-matrix-' . bin2hex(random_bytes(5));
        $realPaths = [];

        foreach (['theme', 'content', 'provisioning'] as $type) {
            $realPaths[$type] = $tempRoot . DIRECTORY_SEPARATOR . $type;
            self::assertTrue(mkdir($realPaths[$type], 0777, true) || is_dir($realPaths[$type]));
        }

        try {
            for ($mask = 0; $mask < 8; $mask++) {
                $overrides = [];
                $expectedKinds = [];
                foreach (['theme', 'content', 'provisioning'] as $index => $type) {
                    $isReal = (($mask >> $index) & 1) === 1;
                    $expectedKinds[$type] = $isReal ? 'explicit' : 'fixture';
                    if ($isReal) {
                        $overrides[$type] = ['packages_path' => $realPaths[$type]];
                    }
                }

                $sources = ConfigurationPackageSources::from(new Configuration([
                    'theme' => ['package' => 'real-theme'],
                    'testing' => ['package_sources' => $overrides],
                ]), 'integration');

                $details = $sources->selectedSourceDetails();
                self::assertSame('integration', $details['theme']['mode']);
                self::assertSame(
                    $expectedKinds['theme'] === 'explicit' ? 'real-theme' : 'tc2-test-fixture',
                    $sources->themePackageId(),
                );
                foreach (['theme', 'content', 'provisioning'] as $type) {
                    self::assertSame($expectedKinds[$type], $details[$type]['kind'], 'Combination mask: ' . $mask . ', type: ' . $type);
                    self::assertSame('integration', $details[$type]['mode']);
                    $expectedPath = $expectedKinds[$type] === 'explicit'
                        ? realpath($realPaths[$type])
                        : realpath($root . '/' . $fixturePaths[$type]);
                    self::assertSame($expectedPath, $details[$type]['path']);
                }
            }
        } finally {
            foreach ($realPaths as $path) {
                rmdir($path);
            }
            rmdir($tempRoot);
        }
    }

    public function testUsesAllConfiguredSourcesInIntegrationMode(): void
    {
        $root = dirname(__DIR__, 3);
        $sources = ConfigurationPackageSources::from(new Configuration([
            'theme' => ['package' => 'legacy-theme'],
            'testing' => [
                'package_sources' => [
                    'theme' => [
                        'packages_path' => $root . '/config/themes',
                        'package' => 'tc2-test',
                    ],
                    'content' => ['packages_path' => $root . '/config/content'],
                    'provisioning' => ['packages_path' => $root . '/config/provisioning'],
                ],
            ],
        ]), 'integration');

        $details = $sources->selectedSourceDetails();

        self::assertSame(realpath($root . '/config/themes'), $details['theme']['path']);
        self::assertSame(realpath($root . '/config/content'), $details['content']['path']);
        self::assertSame(realpath($root . '/config/provisioning'), $details['provisioning']['path']);
        self::assertSame('tc2-test-fixture', $sources->themePackageId());
        self::assertSame('explicit', $details['theme']['kind']);
        self::assertSame('explicit', $details['content']['kind']);
        self::assertSame('explicit', $details['provisioning']['kind']);
    }

    public function testDoesNotFallBackWhenAnExplicitPathIsInvalid(): void
    {
        $sources = ConfigurationPackageSources::from(new Configuration([
            'testing' => [
                'package_sources' => [
                    'content' => ['packages_path' => '/path/that/does/not/exist'],
                ],
            ],
        ]), 'integration');

        $this->expectException(PackageSourceException::class);
        $sources->contentPackagesPath();
    }

    public function testRejectsUnsupportedTestMode(): void
    {
        $this->expectException(PackageSourceException::class);
        ConfigurationPackageSources::from(new Configuration([]), 'unknown');
    }
}
