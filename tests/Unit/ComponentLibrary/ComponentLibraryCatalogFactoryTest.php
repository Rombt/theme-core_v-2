<?php

declare(strict_types=1);

namespace Tests\Unit\ComponentLibrary;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalogFactory;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDescriptor;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistration;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistry;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;

final class ComponentLibraryCatalogFactoryTest extends TestCase
{
    public function testAggregatesLibrariesFromMultiplePackages(): void
    {
        $catalog = (new ComponentLibraryCatalogFactory())->create([
            $this->package('package-one'),
            $this->package('package-two'),
        ]);
        self::assertCount(2, $catalog->all());
        self::assertNotNull($catalog->find('package-one', 'general'));
        self::assertNotNull($catalog->find('package-two', 'general'));
    }

    public function testRejectsAllRegistrationsForConflictingCompositeIdentity(): void
    {
        $catalog = (new ComponentLibraryCatalogFactory())->create([
            $this->package('package-one'),
            $this->package('package-one'),
        ]);
        self::assertSame([], $catalog->all());
        self::assertCount(1, $catalog->diagnostics());
        self::assertSame('component_library_identity_conflict', $catalog->diagnostics()[0]->code);
    }

    private function package(string $packageId): ThemeConfigurationPackage
    {
        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '1.0',
            'id' => 'general',
            'name' => 'General',
            'status' => 'ready',
        ]);
        $registry = new ComponentLibraryRegistry([
            new ComponentLibraryRegistration(new PackageId($packageId), $descriptor),
        ]);
        $source = new class($packageId) implements ThemePackageInterface {
            public function __construct(private string $id) {}
            public function id(): PackageId { return new PackageId($this->id); }
            public function path(): string { return '/unused'; }
            public function configuration(): array { return []; }
        };
        return new ThemeConfigurationPackage($source, new DomainCollection(), $registry);
    }
}
