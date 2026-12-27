<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeIR\Domains\Templates;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNode;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionType;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\NodeFunctionDefinitionCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTreeBuilder;

final class TemplateTreeBuilderTest extends TestCase
{
    public function testOverridesReplaceCompleteSlotGroupsAndPreserveUntouchedDefaults(): void
    {
        $layout = new Composition(
            'layout',
            new CompositionType('layout'),
            'layout/classic',
            Rendering::Template,
        );
        $layout->setDefaultChildren(new CompositionNodeCollection([
            $this->compositionChild('default-a', 'leaf-a', 1),
            $this->compositionChild('default-b', 'leaf-b', 2),
            $this->compositionChild('default-c', 'leaf-c', 1),
        ]));

        $overrides = new CompositionNodeCollection([
            $this->compositionChild('override-a', 'leaf-override-a', 1),
            $this->compositionChild('override-b', 'leaf-override-b', 1),
            $this->compositionChild('override-c', 'leaf-override-c', 3),
        ]);

        $root = new Composition(
            'root',
            new CompositionType('template'),
            'root/classic',
            Rendering::Template,
        );
        $root->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode(
                'layout-reference',
                null,
                'layout',
                null,
                $overrides,
            ),
        ]));

        $compositions = new CompositionCollection([$layout]);
        foreach ([
            'leaf-a',
            'leaf-b',
            'leaf-c',
            'leaf-override-a',
            'leaf-override-b',
            'leaf-override-c',
        ] as $id) {
            $compositions->add(new Composition(
                $id,
                new CompositionType('node'),
                $id . '/classic',
                Rendering::Inline,
            ));
        }

        $tree = (new TemplateTreeBuilder(
            new NodeCollection(),
            $compositions,
            new NodeFunctionDefinitionCollection(),
        ))->build($root);

        $layoutNode = $tree->roots()[0]->children()[0];
        self::assertTrue($layoutNode->hasInstanceOverrides());
        self::assertSame(['root', 'layout-reference'], $layoutNode->instancePath());

        self::assertSame(
            ['override-a', 'override-b', 'default-b', 'override-c'],
            array_map(
                static fn ($child): string => $child->id(),
                $layoutNode->children(),
            ),
        );
    }

    public function testDefaultChildrenRemainUnchangedWhenNoOverridesAreProvided(): void
    {
        $layout = new Composition(
            'layout',
            new CompositionType('layout'),
            'layout/classic',
            Rendering::Template,
        );
        $layout->setDefaultChildren(new CompositionNodeCollection([
            $this->compositionChild('first', 'leaf-first', 1),
            $this->compositionChild('second', 'leaf-second', 2),
            $this->compositionChild('third', 'leaf-third', 1),
        ]));

        $root = new Composition(
            'root',
            new CompositionType('template'),
            'root/classic',
            Rendering::Template,
        );
        $root->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode(
                'layout-reference',
                null,
                'layout',
                null,
                new CompositionNodeCollection(),
            ),
        ]));

        $compositions = new CompositionCollection([
            $layout,
            new Composition('leaf-first', new CompositionType('node'), 'first', Rendering::Inline),
            new Composition('leaf-second', new CompositionType('node'), 'second', Rendering::Inline),
            new Composition('leaf-third', new CompositionType('node'), 'third', Rendering::Inline),
        ]);

        $tree = (new TemplateTreeBuilder(
            new NodeCollection(),
            $compositions,
            new NodeFunctionDefinitionCollection(),
        ))->build($root);

        self::assertFalse($tree->roots()[0]->children()[0]->hasInstanceOverrides());
        self::assertSame(
            ['root', 'layout-reference'],
            $tree->roots()[0]->children()[0]->instancePath(),
        );
        self::assertSame(
            ['first', 'second', 'third'],
            array_map(
                static fn ($child): string => $child->id(),
                $tree->roots()[0]->children()[0]->children(),
            ),
        );
    }

    public function testRejectsCircularCompositionReferences(): void
    {
        $root = new Composition(
            'root',
            new CompositionType('template'),
            'root/classic',
            Rendering::Template,
        );
        $root->setDefaultChildren(new CompositionNodeCollection([
            $this->compositionChild('self', 'root', 1),
        ]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Circular Composition reference detected: root -> root.');

        (new TemplateTreeBuilder(
            new NodeCollection(),
            new CompositionCollection([$root]),
            new NodeFunctionDefinitionCollection(),
        ))->build($root);
    }


    public function testAllowsNodeWithoutRenderingInCompositionTree(): void
    {
        $node = new \Rombt\ThemeCore\ThemeComponents\Domains\Nodes\Node(
            'page-content',
            new \Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeType('content'),
            null,
            'Page Content',
        );

        $root = new Composition(
            'index',
            new CompositionType('template'),
            'index',
            Rendering::Template,
        );
        $root->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode(
                'page-content-instance',
                'page-content',
                null,
                null,
                new CompositionNodeCollection(),
            ),
        ]));

        $tree = (new TemplateTreeBuilder(
            new NodeCollection([$node]),
            new CompositionCollection(),
            new NodeFunctionDefinitionCollection(),
        ))->build($root);

        self::assertNull($tree->roots()[0]->children()[0]->rendering());
    }

    private function compositionChild(
        string $id,
        string $compositionId,
        int $slot,
    ): CompositionNode {
        return new CompositionNode(
            $id,
            null,
            $compositionId,
            $slot,
            new CompositionNodeCollection(),
        );
    }
}
