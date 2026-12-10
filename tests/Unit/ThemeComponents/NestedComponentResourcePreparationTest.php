<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeComponents;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionType;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\Node;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeType;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeComponents\Preparation\ThemeComponentResourcePreparer;
use Rombt\ThemeCore\ThemeComponents\ThemeComponent;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;

final class NestedComponentResourcePreparationTest extends TestCase
{
    private string $resourceRoot;

    protected function setUp(): void
    {
        $this->resourceRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'theme-core-nested-resources-'
            . bin2hex(random_bytes(5));

        $directory = $this->resourceRoot
            . DIRECTORY_SEPARATOR . 'components'
            . DIRECTORY_SEPARATOR . 'page'
            . DIRECTORY_SEPARATOR . 'full-width';

        mkdir($directory, 0777, true);
        file_put_contents($directory . DIRECTORY_SEPARATOR . 'classic.php', '<main></main>');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->resourceRoot);
    }

    public function testPreparationAcceptsNestedNodeAndCompositionResources(): void
    {
        $node = new Node(
            id: 'page-container',
            type: new NodeType('layout'),
            resource: 'page/full-width',
            name: 'Page Container',
            rendering: Rendering::Inline,
        );

        $composition = new Composition(
            id: 'page-full-width',
            type: new CompositionType('template'),
            resource: 'page/full-width',
            rendering: Rendering::Inline,
        );

        $components = new ThemeComponentCollection([
            new ThemeComponent(
                new ComponentId('nodes'),
                new NodesComponent(new NodeCollection([$node])),
            ),
            new ThemeComponent(
                new ComponentId('compositions'),
                new CompositionsComponent(new CompositionCollection([$composition])),
            ),
        ]);

        $diagnostics = new DiagnosticsService(
            new DiagnosticCollector(),
            new DiagnosticReportBuilder(),
        );

        (new ThemeComponentResourcePreparer())->prepare(
            $components,
            $this->resourceRoot,
            'classic',
            true,
            $diagnostics,
        );

        $preparedNode = $components->find(new ComponentId('nodes'))
            ->component()->nodes()->find('page-container');
        $preparedComposition = $components->find(new ComponentId('compositions'))
            ->component()->compositions()->find('page-full-width');

        self::assertSame('page/full-width', $preparedNode->resource());
        self::assertFalse($preparedNode->resourceSkipped());
        self::assertSame('page/full-width', $preparedComposition->resource());
        self::assertFalse($preparedComposition->resourceSkipped());
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (new \FilesystemIterator($directory) as $item) {
            if ($item->isDir() && !$item->isLink()) {
                $this->removeDirectory($item->getPathname());
                continue;
            }

            unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
