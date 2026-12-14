<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeIR\Domains\Templates;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionType;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\Node;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeType;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\ThemeComponents\ThemeComponent;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplatesThemeIrResolver;

final class TemplatesThemeIrResolverTest extends TestCase
{
    public function testOnlyRootTemplateRenderingsBecomeStandaloneTemplates(): void
    {
        $compositions = new CompositionCollection([
            $this->composition('index', Rendering::Template),
            $this->composition('header', Rendering::Header),
            $this->composition('footer', Rendering::Footer),
            $this->composition('sidebar', Rendering::Sidebar),
            $this->composition('inline-layout', Rendering::Inline),
            $this->composition('reusable-part', Rendering::TemplatePart),
            $this->composition('unused-part', Rendering::TemplatePart),
        ]);

        $components = new ThemeComponentCollection([
            new ThemeComponent(
                new ComponentId('compositions'),
                new CompositionsComponent($compositions),
            ),
            new ThemeComponent(
                new ComponentId('nodes'),
                new NodesComponent(new NodeCollection([
                    new Node(
                        id: 'standalone-part-node',
                        type: new NodeType('layout'),
                        resource: 'sections/standalone-part-node',
                        name: 'Standalone Part Node',
                        rendering: Rendering::TemplatePart,
                    ),
                ])),
            ),
        ]);

        $templates = (new TemplatesThemeIrResolver())->resolve($components);

        self::assertSame(
            ['index', 'header', 'footer', 'sidebar'],
            array_map(
                static fn ($template): string => $template->identity()->value(),
                $templates->templates()->all(),
            ),
        );

        self::assertSame(
            ['reusable-part', 'unused-part', 'standalone-part-node'],
            array_map(
                static fn ($definition): string => $definition->compositionId()
                    ?? $definition->nodeId(),
                $templates->templatePartDefinitions(),
            ),
        );
    }

    private function composition(
        string $id,
        Rendering $rendering,
    ): Composition {
        return new Composition(
            id: $id,
            type: new CompositionType('template'),
            resource: null,
            rendering: $rendering,
        );
    }
}
