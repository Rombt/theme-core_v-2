<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeIR\Domains\Templates;

use LogicException;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\Contracts\ThemeComponentInterface;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponent;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateIdentity;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateNodeType;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\Resource as TemplateResource;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;
use Rombt\ThemeCore\ThemeIR\Contracts\ThemeIrResolverInterface;
use Rombt\ThemeCore\ThemeIR\FunctionDefinition;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\Resource;
use Rombt\ThemeCore\ThemeIR\IrId;

final readonly class TemplatesThemeIrResolver implements ThemeIrResolverInterface
{
    public function supports(
        ThemeComponentInterface $component,
    ): bool {
        return $component instanceof CompositionsComponent;
    }

    public function resolve(ThemeComponentCollection $components): Templates
    {
        $compositionsComponent = $this->getComponent(
            $components,
            'compositions',
            CompositionsComponent::class,
        );

        $nodesComponent = $this->getComponent(
            $components,
            'nodes',
            NodesComponent::class,
        );

        $functionDefinitions = [];

        foreach ($nodesComponent->nodes() as $node) {
            $function = $node->function();

            if ($function === null) {
                continue;
            }

            $functionDefinitions[$node->id()] = new FunctionDefinition(
                enabled: $function->enabled(),
                resource: new Resource($node->resource()),
                order: $function->order(),
            );
        }

        $treeBuilder = new TemplateTreeBuilder(
            nodes: $nodesComponent->nodes(),
            compositions: $compositionsComponent->compositions(),
            functionDefinitions: new NodeFunctionDefinitionCollection(
                $functionDefinitions,
            ),
        );

        $templates = [];
        $templatePartDefinitions = [];

        foreach ($compositionsComponent->compositions() as $composition) {
            if ($composition->rendering() === Rendering::TemplatePart) {
                $templatePartDefinitions[] = $treeBuilder
                    ->build($composition)
                    ->roots()[0];

                continue;
            }

            if (!$this->isRootTemplateRendering($composition->rendering())) {
                continue;
            }

            $templates[] = new Template(
                identity: new TemplateIdentity(
                    $composition->id(),
                ),
                tree: $treeBuilder->build($composition),
                pageTemplateName: $composition->pageTemplateName(),
                pageTemplateFile: $composition->pageTemplateFile(),
            );
        }

        foreach ($nodesComponent->nodes() as $node) {
            if ($node->rendering() !== Rendering::TemplatePart) {
                continue;
            }

            $templatePartDefinitions[] = new TemplateNode(
                id: $node->id(),
                nodeId: $node->id(),
                compositionId: null,
                type: new TemplateNodeType($node->type()->name()),
                resource: $node->resource() !== null
                    ? new TemplateResource($node->resource())
                    : null,
                function: $functionDefinitions[$node->id()] ?? null,
                rendering: Rendering::TemplatePart,
                slot: null,
                resourceSkipped: $node->resourceSkipped(),
            );
        }

        return new Templates(
            id: new IrId('templates'),
            templates: new TemplateCollection($templates),
            templatePartDefinitions: $templatePartDefinitions,
        );
    }

    private function isRootTemplateRendering(?Rendering $rendering): bool
    {
        return in_array(
            $rendering,
            [
                Rendering::Template,
                Rendering::Header,
                Rendering::Footer,
                Rendering::Sidebar,
            ],
            true,
        );
    }

    /**
     * @template T of ThemeComponentInterface
     *
     * @param class-string<T> $expectedClass
     *
     * @return T
     */
    private function getComponent(
        ThemeComponentCollection $components,
        string $id,
        string $expectedClass,
    ): ThemeComponentInterface {
        $component = $components->find(
            new ComponentId($id),
        );

        if ($component === null) {
            throw new LogicException(
                sprintf(
                    'Theme component "%s" not found.',
                    $id,
                ),
            );
        }

        $value = $component->component();

        if (!$value instanceof $expectedClass) {
            throw new LogicException(
                sprintf(
                    'Theme component "%s" must be an instance of %s.',
                    $id,
                    $expectedClass,
                ),
            );
        }

        return $value;
    }
}
