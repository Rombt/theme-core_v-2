<?php

declare(strict_types=1);

namespace Rombt\\ThemeComponentLibraryBridge\\Tests;

use PHPUnit\\Framework\\TestCase;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryCatalog;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreview;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewExecutionAdapter;
use Rombt\\ThemeCore\\Composition\\Contracts\\CompositionRuntimeInterface;
use Rombt\\ThemeCore\\Composition\\Contracts\\ServiceComposerInterface;
use Rombt\\ThemeComponentLibraryBridge\\Bridge;

final class BridgeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        remove_all_filters(Bridge::CATALOG_FILTER);
        remove_all_filters(Bridge::PREVIEW_FILTER);
    }

    protected function tearDown(): void
    {
        remove_all_filters(Bridge::CATALOG_FILTER);
        remove_all_filters(Bridge::PREVIEW_FILTER);
        parent::tearDown();
    }

    public function testPublishesCatalogAndPreviewFromInitializedRuntime(): void
    {
        $catalog = $this->createStub(ComponentLibraryCatalog::class);
        $preview = $this->createStub(ComponentLibraryPreview::class);
        $services = $this->createMock(ServiceComposerInterface::class);
        $services->expects(self::exactly(2))->method('get')
            ->willReturnMap([
                [ComponentLibraryCatalog::class, $catalog],
                [ComponentLibraryPreview::class, $preview],
            ]);
        $services->expects(self::once())->method('registerInstance')
            ->with(ComponentLibraryPreviewExecutionAdapter::class, self::isInstanceOf(ComponentLibraryPreviewExecutionAdapter::class));

        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        self::assertTrue((new Bridge())->registerRuntime($runtime));
        self::assertSame($catalog, apply_filters(Bridge::CATALOG_FILTER, null));
        self::assertSame($preview, apply_filters(Bridge::PREVIEW_FILTER, null));
    }

    public function testPreservesServicesAlreadyProvidedByFilterChain(): void
    {
        $existingCatalog = $this->createStub(ComponentLibraryCatalog::class);
        $existingPreview = $this->createStub(ComponentLibraryPreview::class);
        $catalogFromRuntime = $this->createStub(ComponentLibraryCatalog::class);
        $previewFromRuntime = $this->createStub(ComponentLibraryPreview::class);

        add_filter(Bridge::CATALOG_FILTER, static fn (): ComponentLibraryCatalog => $existingCatalog, 5);
        add_filter(Bridge::PREVIEW_FILTER, static fn (): ComponentLibraryPreview => $existingPreview, 5);

        $services = $this->createStub(ServiceComposerInterface::class);
        $services->method('get')->willReturnMap([
            [ComponentLibraryCatalog::class, $catalogFromRuntime],
            [ComponentLibraryPreview::class, $previewFromRuntime],
        ]);
        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        self::assertTrue((new Bridge())->registerRuntime($runtime));
        self::assertSame($existingCatalog, apply_filters(Bridge::CATALOG_FILTER, null));
        self::assertSame($existingPreview, apply_filters(Bridge::PREVIEW_FILTER, null));
    }

    public function testRejectsObjectThatIsNotCompositionRuntime(): void
    {
        self::assertFalse((new Bridge())->registerRuntime(new \\stdClass()));
        self::assertNull(apply_filters(Bridge::CATALOG_FILTER, null));
    }

    public function testRejectsInvalidCatalogService(): void
    {
        $services = $this->createStub(ServiceComposerInterface::class);
        $services->method('get')->willReturn(new \\stdClass());
        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        self::assertFalse((new Bridge())->registerRuntime($runtime));
        self::assertNull(apply_filters(Bridge::CATALOG_FILTER, null));
    }

    public function testRuntimeReadyActionConnectsHostRuntime(): void
    {
        $catalog = $this->createStub(ComponentLibraryCatalog::class);
        $preview = $this->createStub(ComponentLibraryPreview::class);
        $services = $this->createStub(ServiceComposerInterface::class);
        $services->method('get')->willReturnMap([
            [ComponentLibraryCatalog::class, $catalog],
            [ComponentLibraryPreview::class, $preview],
        ]);
        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        do_action(Bridge::RUNTIME_READY_ACTION, $runtime);

        self::assertSame($catalog, apply_filters(Bridge::CATALOG_FILTER, null));
        self::assertSame($preview, apply_filters(Bridge::PREVIEW_FILTER, null));
    }
}
