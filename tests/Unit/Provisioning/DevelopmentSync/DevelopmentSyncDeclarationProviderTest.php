<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning\DevelopmentSync;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Provisioning\DevelopmentSync\DevelopmentSyncDeclarationProvider;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;
use RuntimeException;

final class DevelopmentSyncDeclarationProviderTest extends TestCase
{
    public function testRequiresPageCompositionAssignmentsDomain(): void
    {
        $themePackageSource = new class implements ThemePackageInterface {
            public function id(): PackageId
            {
                return new PackageId('test-theme');
            }

            public function path(): string
            {
                return sys_get_temp_dir();
            }

            public function configuration(): array
            {
                return [
                    'demo_import' => [
                        'provisioning_package' => 'test-provisioning',
                    ],
                ];
            }
        };

        $themePackage = new ThemeConfigurationPackage(
            $themePackageSource,
            new DomainCollection(),
        );

        $configuration = new class implements ConfigurationInterface {
            public function get(string $key): mixed
            {
                return null;
            }

            public function all(): array
            {
                return [];
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Page Composition Assignments domain');

        (new DevelopmentSyncDeclarationProvider($configuration))->provide(
            $themePackage,
            'test-project',
            1,
        );
    }
}
