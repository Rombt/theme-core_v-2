<?php

declare(strict_types=1);

namespace Tests\Unit\Configuration;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Configuration\ConfigurationNormalizer;

final class ConfigurationNormalizerTest extends TestCase
{
    private const PROJECT_ROOT = 'F:/web/theme-core_v2';

    public function testNormalizesRelativeFilesystemPathsAgainstProjectRoot(): void
    {
        $normalized = (new ConfigurationNormalizer(self::PROJECT_ROOT))->normalize([
            'paths' => [
                'cache' => '.cache/theme-core',
            ],
            'theme' => [
                'packages_path' => 'config/themes',
                'resource_package' => 'config/themes/lusoria/resources',
            ],
        ]);

        self::assertSame(
            self::PROJECT_ROOT . DIRECTORY_SEPARATOR . '.cache/theme-core',
            $normalized['paths']['cache'],
        );
        self::assertSame(
            self::PROJECT_ROOT . DIRECTORY_SEPARATOR . 'config/themes',
            $normalized['theme']['packages_path'],
        );
        self::assertSame(
            'config/themes/lusoria/resources',
            $normalized['theme']['resource_package'],
        );
    }

    public function testPreservesAbsoluteWindowsFilesystemPaths(): void
    {
        $normalized = (new ConfigurationNormalizer(self::PROJECT_ROOT))->normalize([
            'paths' => [
                'cache' => 'D:/cache/theme-core',
            ],
            'theme' => [
                'packages_path' => 'F:/projects/',
                'resource_package' => 'F:/projects/lusoria/resources',
            ],
        ]);

        self::assertSame('D:/cache/theme-core', $normalized['paths']['cache']);
        self::assertSame('F:/projects/', $normalized['theme']['packages_path']);
        self::assertSame(
            'F:/projects/lusoria/resources',
            $normalized['theme']['resource_package'],
        );
    }

    public function testPreservesAbsoluteUnixFilesystemPaths(): void
    {
        $normalized = (new ConfigurationNormalizer(self::PROJECT_ROOT))->normalize([
            'paths' => [
                'cache' => '/var/cache/theme-core',
            ],
            'theme' => [
                'packages_path' => '/srv/theme-packages',
                'resource_package' => '/srv/theme-packages/lusoria/resources',
            ],
        ]);

        self::assertSame('/var/cache/theme-core', $normalized['paths']['cache']);
        self::assertSame('/srv/theme-packages', $normalized['theme']['packages_path']);
        self::assertSame(
            '/srv/theme-packages/lusoria/resources',
            $normalized['theme']['resource_package'],
        );
    }

    public function testPreservesAbsoluteUncPaths(): void
    {
        $normalized = (new ConfigurationNormalizer(self::PROJECT_ROOT))->normalize([
            'paths' => [
                'cache' => '\\\\server\\share\\cache',
            ],
            'theme' => [
                'packages_path' => '\\\\server\\share\\packages',
                'resource_package' => '\\\\server\\share\\packages\\lusoria\\resources',
            ],
        ]);

        self::assertSame('\\\\server\\share\\cache', $normalized['paths']['cache']);
        self::assertSame(
            '\\\\server\\share\\packages',
            $normalized['theme']['packages_path'],
        );
        self::assertSame(
            '\\\\server\\share\\packages\\lusoria\\resources',
            $normalized['theme']['resource_package'],
        );
    }


    public function testNormalizesProvisioningAndTestingPackageSourcePaths(): void
    {
        $normalized = (new ConfigurationNormalizer(self::PROJECT_ROOT))->normalize([
            'provisioning' => ['packages_path' => 'config/provisioning'],
            'testing' => [
                'package_sources' => [
                    'theme' => ['packages_path' => 'config/themes'],
                    'content' => ['packages_path' => 'D:/projects/content'],
                    'provisioning' => ['packages_path' => 'config/provisioning'],
                ],
            ],
        ]);

        self::assertSame(
            self::PROJECT_ROOT . DIRECTORY_SEPARATOR . 'config/provisioning',
            $normalized['provisioning']['packages_path'],
        );
        self::assertSame(
            self::PROJECT_ROOT . DIRECTORY_SEPARATOR . 'config/themes',
            $normalized['testing']['package_sources']['theme']['packages_path'],
        );
        self::assertSame(
            'D:/projects/content',
            $normalized['testing']['package_sources']['content']['packages_path'],
        );
        self::assertSame(
            self::PROJECT_ROOT . DIRECTORY_SEPARATOR . 'config/provisioning',
            $normalized['testing']['package_sources']['provisioning']['packages_path'],
        );
    }

    public function testKeepsTypedOutputPathResolutionUnchanged(): void
    {
        $normalized = (new ConfigurationNormalizer(self::PROJECT_ROOT))->normalize([
            'paths' => [
                'output' => [
                    'absolute' => 'D:/generated/themes',
                ],
            ],
        ]);

        self::assertSame(
            'D:/generated/themes',
            $normalized['paths']['output'],
        );
    }
}
