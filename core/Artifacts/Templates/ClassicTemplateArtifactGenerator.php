<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\Templates;

use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\Artifact;
use Rombt\ThemeCore\Artifacts\ArtifactId;
use Rombt\ThemeCore\Artifacts\ArtifactType;
use Rombt\ThemeCore\Artifacts\Contracts\ArtifactCollectionInterface;
use Rombt\ThemeCore\Artifacts\Contracts\ArtifactGeneratorInterface;
use Rombt\ThemeCore\Artifacts\Templates\Contracts\TemplateNodeMaterializerInterface;
use Rombt\ThemeCore\Artifacts\Templates\Contracts\TemplateTreeRendererInterface;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplatesInterface;
use Rombt\ThemeCore\ThemeIR\ThemeIR;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateIdentity;
use Rombt\ThemeCore\Contracts\Logging\LoggerInterface;

final readonly class ClassicTemplateArtifactGenerator implements ArtifactGeneratorInterface
{
    private DiagnosticsService $diagnostics;
    private LoggerInterface $logger;

    public function __construct(
        private TemplateTreeRendererInterface $renderer,
        private TemplateNodeMaterializerInterface $nodeMaterializer,
        private ClassicTemplatePathResolver $pathResolver,
        Application $app,
    ) {
        $context = $app->getContext();

        $this->diagnostics = $context->get(
            ApplicationContextKeys::DIAGNOSTICS,
        );

        $this->logger = $context->get(
            ApplicationContextKeys::LOGGER,
        );
    }

    public function source(): string
    {
        return ThemeIR::class;
    }

    public function generate(
        object $source,
        ArtifactCollectionInterface $artifacts,
    ): void {
        if (!$source instanceof ThemeIR) {
            return;
        }

        foreach ($source->all() as $concept) {
            if (!$concept instanceof TemplatesInterface) {
                continue;
            }

            // Shared template-part artifacts belong to definitions. Occurrences
            // with instance overrides receive separate artifacts below.
            foreach ($concept->templatePartDefinitions() as $definition) {
                $this->generateTemplatePartDefinitionArtifact(
                    $definition,
                    $artifacts,
                );

                $definitionIdentity = new TemplateIdentity(
                    $definition->compositionId()
                        ?? $definition->nodeId()
                        ?? $definition->id(),
                );
                $this->generateTemplatePartInstanceArtifacts(
                    $definition->children(),
                    $definitionIdentity,
                    $artifacts,
                );
            }

            foreach ($concept->templates() as $template) {
                $identity = $template->identity()->value();

                $content = $this->renderer->render($template);
                $pageTemplateName = $template->pageTemplateName();
                $rootRendering = $template->tree()->roots()[0]->rendering();

                if ($rootRendering === null) {
                    throw new \LogicException(
                        sprintf('Root template "%s" must define Rendering.', $identity),
                    );
                }

                if ($pageTemplateName !== null) {
                    $content = $this->pageTemplateHeader($pageTemplateName) . $content;
                }

                $artifacts->add(
                    new Artifact(
                        id: new ArtifactId(
                            sprintf(
                                'template:classic:%s',
                                $identity,
                            ),
                        ),
                        type: ArtifactType::FILE,
                        destination: $this->pathResolver->templateDestination(
                            $identity,
                            $template->pageTemplateFile(),
                            $rootRendering->value,
                        ),
                        content: $content,
                        metadata: [
                            'architecture' => 'classic',
                            'template' => $identity,
                            'role' => 'template',
                            'page_template' => $pageTemplateName,
                        ],
                    ),
                );

                $this->generateSpecialRenderingArtifacts(
                    $template->tree()->roots(),
                    $template->identity(),
                    $artifacts,
                    true,
                );
                $this->generateTemplatePartInstanceArtifacts(
                    $template->tree()->roots(),
                    $template->identity(),
                    $artifacts,
                );
            }
        }
    }

    /**
     * @param list<TemplateNode> $nodes
     */
    private function generateTemplatePartInstanceArtifacts(
        array $nodes,
        TemplateIdentity $templateIdentity,
        ArtifactCollectionInterface $artifacts,
    ): void {
        foreach ($nodes as $node) {
            if ($node->rendering()?->value === 'template-part'
                && $node->hasInstanceOverrides()
                && $node->resource() !== null
            ) {
                $type = $node->type()->value();
                $resourceId = $node->resource()->value();
                $definitionId = $node->compositionId() ?? $node->nodeId() ?? $node->id();

                if (!$this->isSupportedType($type)) {
                    $this->diagnoseUnknownType(
                        $node,
                        $templateIdentity,
                        $type,
                    );
                } else {
                    $destination = $this->pathResolver->templatePartInstanceDestination(
                        $type,
                        $templateIdentity->value(),
                        $node->instancePath(),
                    );

                    $artifacts->add(
                        new Artifact(
                            id: new ArtifactId(
                                sprintf(
                                    'template-part:classic:instance:%s:%s',
                                    $templateIdentity->value(),
                                    str_replace('/', ':', $destination),
                                ),
                            ),
                            type: ArtifactType::FILE,
                            destination: $destination,
                            content: $this->nodeMaterializer
                                ->materializeTemplatePart(
                                    $node,
                                    $templateIdentity,
                                )
                                ->content(),
                            metadata: [
                                'architecture' => 'classic',
                                'template' => $templateIdentity->value(),
                                'definition_id' => $definitionId,
                                'definition_type' => $node->compositionId() !== null
                                    ? 'composition'
                                    : 'node',
                                'resource' => $resourceId,
                                'role' => 'template-part',
                                'instance' => true,
                            ],
                        ),
                    );
                }
            }

            $this->generateTemplatePartInstanceArtifacts(
                $node->children(),
                $templateIdentity,
                $artifacts,
            );
        }
    }

    private function pageTemplateHeader(string $name): string
    {
        return "<?php\n/*\nTemplate Name: " . $name . "\n*/\n?>\n";
    }

    private function generateTemplatePartDefinitionArtifact(
        TemplateNode $definition,
        ArtifactCollectionInterface $artifacts,
    ): void {
        $resource = $definition->resource();

        if ($resource === null) {
            return;
        }

        $definitionId = $definition->compositionId()
            ?? $definition->nodeId()
            ?? $definition->id();
        $definitionType = $definition->compositionId() !== null
            ? 'composition'
            : 'node';
        $identity = new TemplateIdentity($definitionId);
        $type = $definition->type()->value();

        if (
            $definition->destination() === null
            && !$this->isSupportedType($type)
        ) {
            $this->diagnoseUnknownType(
                $definition,
                $identity,
                $type,
            );

            return;
        }

        $resourceId = $resource->value();
        $destination = $this->pathResolver->templatePartDestinationFromConfiguration(
            $type,
            $resourceId,
            $definition->destination(),
        );

        $artifacts->add(
            new Artifact(
                id: new ArtifactId(
                    sprintf(
                        'template-part:classic:%s:%s:%s',
                        $definitionType,
                        $definitionId,
                        str_replace('/', ':', $destination),
                    ),
                ),
                type: ArtifactType::FILE,
                destination: $destination,
                content: $this->nodeMaterializer
                    ->materializeTemplatePart(
                        $definition,
                        $identity,
                    )
                    ->content(),
                metadata: [
                    'architecture' => 'classic',
                    'definition_id' => $definitionId,
                    'definition_type' => $definition->compositionId() !== null
                        ? 'composition'
                        : 'node',
                    'resource' => $resourceId,
                    'role' => 'template-part',
                ],
            ),
        );
    }

    /**
     * search-form and comments remain occurrence-aware special renderings:
     * their WordPress calls are emitted in the containing Template, while
     * their optional special files are generated from the encountered node.
     *
     * @param list<TemplateNode> $nodes
     */
    private function generateSpecialRenderingArtifacts(
        array $nodes,
        TemplateIdentity $templateIdentity,
        ArtifactCollectionInterface $artifacts,
        bool $isRoot = false,
    ): void {
        foreach ($nodes as $node) {
            if (
                !$isRoot
                && $this->isGeneratedSpecialRendering($node)
            ) {
                $this->generateSpecialRenderingArtifact(
                    $node,
                    $templateIdentity,
                    $artifacts,
                );
            }

            $this->generateSpecialRenderingArtifacts(
                $node->children(),
                $templateIdentity,
                $artifacts,
            );
        }
    }

    private function generateSpecialRenderingArtifact(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
        ArtifactCollectionInterface $artifacts,
    ): void {
        $resource = $node->resource();

        if ($resource === null) {
            return;
        }

        $rendering = $node->rendering()?->value;

        if ($rendering === null) {
            return;
        }
        $destination = $this->pathResolver->specialRenderingDestination($rendering);
        $resourceId = $resource->value();

        $artifacts->add(
            new Artifact(
                id: new ArtifactId(
                    sprintf(
                        'template-part:classic:%s:%s',
                        $templateIdentity->value(),
                        str_replace('/', ':', $destination),
                    ),
                ),
                type: ArtifactType::FILE,
                destination: $destination,
                content: $this->nodeMaterializer
                    ->materializeTemplatePart(
                        $node,
                        $templateIdentity,
                    )
                    ->content(),
                metadata: [
                    'architecture' => 'classic',
                    'template' => $templateIdentity->value(),
                    'resource' => $resourceId,
                    'role' => $rendering,
                ],
            ),
        );
    }

    private function isGeneratedSpecialRendering(
        TemplateNode $node,
    ): bool {
        return in_array(
            $node->rendering()?->value,
            ['search-form', 'comments'],
            true,
        ) && $node->resource() !== null;
    }

    private function isSupportedType(
        string $type,
    ): bool {
        return in_array(
            $type,
            [
                'layout',
                'post',
                'page',
                'product',
                'navigation',
                'form',
                'common',
            ],
            true,
        );
    }

    private function diagnoseUnknownType(
        TemplateNode $node,
        TemplateIdentity $identity,
        string $type,
    ): void {
        $metadata = [
            'definition' => $identity,
            'node' => $node,
            'resource' => $node->resource()?->value(),
            'type' => $type,
            'rendering' => $node->rendering()?->value,
            'architecture' => 'classic',
        ];

        $this->diagnostics->create(
            level: DiagnosticLevel::ERROR,
            message: sprintf(
                'Unknown template node type "%s".',
                $type,
            ),
            context: new DiagnosticContext($metadata),
            metadata: $metadata,
        );
    }
}
