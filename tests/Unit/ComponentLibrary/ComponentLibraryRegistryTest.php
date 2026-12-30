<?php

declare(strict_types=1);

namespace Tests\Unit\ComponentLibrary;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDescriptor;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistration;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistry;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;

final class ComponentLibraryRegistryTest extends TestCase
{
    public function testAllowsSameLibraryIdInDifferentPackages(): void
    {
        $registry = new ComponentLibraryRegistry([
            $this->registration('package-one'),
            $this->registration('package-two'),
        ]);
        self::assertCount(2, $registry->all());
        self::assertNotNull($registry->find('package-one', 'general'));
        self::assertNotNull($registry->find('package-two', 'general'));
    }

    public function testRejectsDuplicateIdentityWithinPackage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate Component Library identity');
        new ComponentLibraryRegistry([
            $this->registration('package-one'),
            $this->registration('package-one'),
        ]);
    }

    private function registration(string $packageId): ComponentLibraryRegistration
    {
        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'general',
            'name' => 'General',
            'status' => 'ready',
        ]);
        return new ComponentLibraryRegistration(new PackageId($packageId), $descriptor);
    }
}
