<?php

declare(strict_types=1);

namespace Tests\ThemeCoreRuntimeHost;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreview;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\Composition\Contracts\ServiceComposerInterface;
use Rombt\ThemeComponentLibraryBridge\Bridge;
use Rombt\ThemeCoreRuntimeHost\RuntimePublisher;

final class RuntimePublisherTest extends TestCase
{
    private Bridge $bridge;

    protected function setUp(): void
    {
        parent::setUp();
        remove_all_filters(Bridge::CATALOG_FILTER);
        $this->bridge = new Bridge();
        add_action(Bridge::RUNTIME_READY_ACTION, [$this->bridge, 'registerRuntime'], 10, 1);
    }

    protected function tearDown(): void
    {
        remove_action(Bridge::RUNTIME_READY_ACTION, [$this->bridge, 'registerRuntime'], 10);
        remove_all_filters(Bridge::CATALOG_FILTER);
        parent::tearDown();
    }

    public function testPublishedRuntimeIsConsumedByTheComponentLibraryBridge(): void
    {
        $catalog = $this->createStub(ComponentLibraryCatalog::class);
        $services = $this->createMock(ServiceComposerInterface::class);
        $preview = $this->createStub(ComponentLibraryPreview::class);
        $services->expects(self::exactly(2))
            ->method('get')
            ->willReturnMap([
                [ComponentLibraryCatalog::class, $catalog],
                [ComponentLibraryPreview::class, $preview],
            ]);

        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        (new RuntimePublisher())->publish($runtime);

        self::assertSame($catalog, apply_filters(Bridge::CATALOG_FILTER, null));
    }
}
