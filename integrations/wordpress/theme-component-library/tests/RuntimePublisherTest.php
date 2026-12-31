<?php

declare(strict_types=1);

namespace Tests\ThemeCoreRuntimeHost;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\Composition\Contracts\ServiceComposerInterface;
use Rombt\ThemeComponentLibraryBridge\Bridge;
use Rombt\ThemeCoreRuntimeHost\RuntimePublisher;

final class RuntimePublisherTest extends TestCase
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

    public function testPublishedRuntimeIsConsumedByTheComponentLibraryBridge(): void
    {
        $catalog = $this->createStub(ComponentLibraryCatalog::class);
        $services = $this->createMock(ServiceComposerInterface::class);
        $services->expects(self::once())
            ->method('get')
            ->with(ComponentLibraryCatalog::class)
            ->willReturn($catalog);

        $runtime = $this->createStub(CompositionRuntimeInterface::class);
        $runtime->method('services')->willReturn($services);

        (new RuntimePublisher())->publish($runtime);

        self::assertSame($catalog, apply_filters(Bridge::CATALOG_FILTER, null));
    }
}
