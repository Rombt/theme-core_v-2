<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Rombt\ThemeCore\ThemeConfiguration\DiscoveredPackage;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemePackageRegistryBuilder;

final class ThemePackageRegistryBuilderTest extends TestCase
{
    public function testRejectsDuplicateGlobalPackageIds(): void
    {
        $package = new DiscoveredPackage(
            id: new PackageId('shared'),
            configuration: [],
            path: '/packages/shared',
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Duplicate global Theme package ID "shared".');
        (new ThemePackageRegistryBuilder())->build([$package, $package]);
    }
}
