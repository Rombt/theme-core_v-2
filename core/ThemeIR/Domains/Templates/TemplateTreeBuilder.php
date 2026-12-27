<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeIR\Domains\Templates;

use LogicException;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNode;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateNodeType;

final readonly class TemplateTreeBuilder
{
    public function __construct(
        private NodeCollection $nodes,
        private CompositionCollection $compositions,
        private NodeFunctionDefinitionCollection $functionDefinitions,
    ) {
    }

    public function build(Composition $composition): TemplateTree
    {
        return new TemplateTree(
            roots: [
                $this->buildComposition(
                    $composition,
                    [$composition->id()],
                    [$composition->id()],
                ),
            ],
        );
    }

    /**
     * @param array<int, string> $compositionStack
     * @param list<string> $instancePath
     * @return list<TemplateNode>
     */
    private function buildNodes(
        CompositionNodeCollection $nodes,
        array $compositionStack,
        array $instancePath,
    ): array {
        $result = [];

        foreach ($nodes as $node) {
            $result[] = $this->buildNode($node, $compositionStack, $instancePath);
        }

        return $result;
    }

    /**
     * @param array<int, string> $compositionStack
     * @param list<string> $instancePath
     */
    private function buildNode(
        CompositionNode $compositionNode,
        array $compositionStack,
        array $instancePath,
    ): TemplateNode {
        if ($compositionNode->nodeId() !== null) {
            return $this->buildNodeReference($compositionNode, $instancePath);
        }

        if ($compositionNode->compositionId() !== null) {
            return $this->buildCompositionReference(
                $compositionNode,
                $compositionStack,
                $instancePath,
            );
        }

        throw new LogicException(
            sprintf(
                'Composition node "%s" must reference a node or composition.',
                $compositionNode->id(),
            ),
        );
    }

    /**
     * @param list<string> $instancePath
     */
    private function buildNodeReference(
        CompositionNode $compositionNode,
        array $instancePath,
    ): TemplateNode {
        $node = $this->nodes->find($compositionNode->nodeId());

        if ($node === null) {
            throw new LogicException(
                sprintf(
                    'Node "%s" not found.',
                    $compositionNode->nodeId(),
                ),
            );
        }

        return new TemplateNode(
            id: $compositionNode->id(),
            nodeId: $node->id(),
            compositionId: null,
            type: new TemplateNodeType($node->type()->name()),
            resource: $node->resource() !== null
                ? new Resource($node->resource())
                : null,
            function: $this->functionDefinitions->find($node->id()),
            rendering: $node->rendering(),
            slot: $compositionNode->slot(),
            resourceSkipped: $node->resourceSkipped(),
            instancePath: [...$instancePath, $compositionNode->id()],
        );
    }

    /**
     * @param array<int, string> $compositionStack
     * @param list<string> $instancePath
     */
    private function buildCompositionReference(
        CompositionNode $compositionNode,
        array $compositionStack,
        array $instancePath,
    ): TemplateNode {
        $composition = $this->compositions->find(
            $compositionNode->compositionId(),
        );

        if ($composition === null) {
            throw new LogicException(
                sprintf(
                    'Composition "%s" not found.',
                    $compositionNode->compositionId(),
                ),
            );
        }

        if (in_array($composition->id(), $compositionStack, true)) {
            throw new LogicException(
                sprintf(
                    'Circular Composition reference detected: %s.',
                    implode(' -> ', [...$compositionStack, $composition->id()]),
                ),
            );
        }

        $children = $this->mergeChildrenBySlot(
            $composition->defaultChildren(),
            $compositionNode->overrides(),
        );
        $nodeInstancePath = [...$instancePath, $compositionNode->id()];

        return new TemplateNode(
            id: $compositionNode->id(),
            nodeId: null,
            compositionId: $composition->id(),
            type: new TemplateNodeType($composition->type()->name()),
            resource: $composition->resource() !== null
                ? new Resource($composition->resource())
                : null,
            function: null,
            rendering: $composition->rendering(),
            slot: $compositionNode->slot(),
            children: $this->buildNodes(
                $children,
                [...$compositionStack, $composition->id()],
                $nodeInstancePath,
            ),
            resourceSkipped: $composition->resourceSkipped(),
            destination: $composition->destination(),
            instancePath: $nodeInstancePath,
            hasInstanceOverrides: !$compositionNode->overrides()->isEmpty(),
        );
    }

    /**
     * Replaces default child groups with override groups for matching slots.
     *
     * Groups retain the position of their first occurrence in the defaults.
     * Override-only slots are appended in their declaration order.
     */
    private function mergeChildrenBySlot(
        CompositionNodeCollection $defaults,
        CompositionNodeCollection $overrides,
    ): CompositionNodeCollection {
        if ($overrides->isEmpty()) {
            return $defaults;
        }

        $overrideGroups = $this->groupChildrenBySlot($overrides);
        $merged = [];
        $replacedSlots = [];

        foreach ($defaults as $defaultChild) {
            $slot = $defaultChild->slot();

            if ($slot === null) {
                $merged[] = $defaultChild;

                continue;
            }

            $key = 'slot:' . $slot;

            if (!isset($overrideGroups[$key])) {
                $merged[] = $defaultChild;

                continue;
            }

            if (isset($replacedSlots[$key])) {
                continue;
            }

            $merged = [
                ...$merged,
                ...$overrideGroups[$key],
            ];
            $replacedSlots[$key] = true;
        }

        foreach ($overrideGroups as $key => $overrideGroup) {
            if (isset($replacedSlots[$key])) {
                continue;
            }

            $merged = [
                ...$merged,
                ...$overrideGroup,
            ];
        }

        return new CompositionNodeCollection($merged);
    }

    /**
     * @return array<string, list<CompositionNode>>
     */
    private function groupChildrenBySlot(
        CompositionNodeCollection $children,
    ): array {
        $groups = [];
        $unassignedIndex = 0;

        foreach ($children as $child) {
            $key = $child->slot() === null
                ? 'unassigned:' . $unassignedIndex++
                : 'slot:' . $child->slot();

            $groups[$key][] = $child;
        }

        return $groups;
    }

    /**
     * @param array<int, string> $compositionStack
     * @param list<string> $instancePath
     */
    private function buildComposition(
        Composition $composition,
        array $compositionStack,
        array $instancePath,
    ): TemplateNode {
        return new TemplateNode(
            id: $composition->id(),
            nodeId: null,
            compositionId: $composition->id(),
            type: new TemplateNodeType($composition->type()->name()),
            resource: $composition->resource() !== null
                ? new Resource($composition->resource())
                : null,
            function: null,
            rendering: $composition->rendering(),
            slot: null,
            children: $this->buildNodes(
                $composition->defaultChildren(),
                $compositionStack,
                $instancePath,
            ),
            resourceSkipped: $composition->resourceSkipped(),
            instancePath: $instancePath,
            destination: $composition->destination(),
        );
    }
}