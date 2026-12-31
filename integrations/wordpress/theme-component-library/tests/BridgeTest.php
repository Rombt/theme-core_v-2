<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibraryBridge\Tests;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\Composition\Contracts\ServiceComposerInterface;
use Rombt\ThemeComponentLibraryBridge\Bridge;

final class BridgeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        remove_all_filters(Bridge::CATALOG_FILTER);
    }

    protected function tearDown(): void
    {
        remove_all_filters(Bridge::CATALOG_FILTER);
        parent::tearDown();
    }

    public function testPublishesCatalogFromInitializedRuntime(): void
    {
        $catalog = $this->createStub(ComponentLibraryCatalog::class);
        $services = $this->createMock(ServiceComposerInterface::class);
        $services->expects(self::once())->method('get')
            ->with(ComponentLibraryCatalog::class)->willReturn($catalog);

        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        self::assertTrue((new Bridge())->registerRuntime($runtime));
        self::assertSame($catalog, apply_filters(Bridge::CATALOG_FILTER, null));
    }

    public function testPreservesCatalogAlreadyProvidedByFilterChain(): void
    {
        $existingCatalog = $this->createStub(ComponentLibraryCatalog::class);
        $catalogFromRuntime = $this->createStub(ComponentLibraryCatalog::class);

        add_filter(
            Bridge::CATALOG_FILTER,
            static fn (mixed $catalog): ComponentLibraryCatalog => $existingCatalog,
            5,
            1,
        );

        $services = $this->createStub(ServiceComposerInterface::class);
        $services->method('get')->willReturn($catalogFromRuntime);
        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        self::assertTrue((new Bridge())->registerRuntime($runtime));
        self::assertSame($existingCatalog, apply_filters(Bridge::CATALOG_FILTER, null));
    }

    public function testRejectsObjectThatIsNotCompositionRuntime(): void
    {
        self::assertFalse((new Bridge())->registerRuntime(new \stdClass()));
        self::assertNull(apply_filters(Bridge::CATALOG_FILTER, null));
    }

    public function testRejectsInvalidCatalogService(): void
    {
        $services = $this->createStub(ServiceComposerInterface::class);
        $services->method('get')->willReturn(new \stdClass());
        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        self::assertFalse((new Bridge())->registerRuntime($runtime));
        self::assertNull(apply_filters(Bridge::CATALOG_FILTER, null));
    }

    public function testRuntimeReadyActionConnectsHostRuntime(): void
    {
        $catalog = $this->createStub(ComponentLibraryCatalog::class);
        $services = $this->createStub(ServiceComposerInterface::class);
        $services->method('get')->willReturn($catalog);
        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        do_action(Bridge::RUNTIME_READY_ACTION, $runtime);

        self::assertSame($catalog, apply_filters(Bridge::CATALOG_FILTER, null));
    }
}
