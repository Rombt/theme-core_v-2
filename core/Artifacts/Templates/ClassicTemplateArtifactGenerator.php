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

            foreach ($concept->templates() as $template) {
                $identity = $template->identity()->value();

                $content = $this->renderer->render($template);
                $pageTemplateName = $template->pageTemplateName();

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
                            $template->tree()->roots()[0]->rendering()->value,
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

                $this->generateTemplatePartArtifacts(
                    $template->tree()->roots(),
                    $template->identity(),
                    $artifacts,
                    true,
                );
            }
        }
    }

    private function pageTemplateHeader(string $name): string
    {
        return "<?php\n/*\nTemplate Name: " . $name . "\n*/\n?>\n";
    }

    /**
     * @param array<TemplateNode> $nodes
     */
    private function generateTemplatePartArtifacts(
        array $nodes,
        TemplateIdentity $templateIdentity,
        ArtifactCollectionInterface $artifacts,
        bool $isRoot = false,
    ): void {
        foreach ($nodes as $node) {
            if (
                !$isRoot
                && $this->isGeneratedTemplatePart($node)
            ) {
                $this->generateTemplatePartArtifact(
                    $node,
                    $templateIdentity,
                    $artifacts,
                );
            }

            $this->generateTemplatePartArtifacts(
                $node->children(),
                $templateIdentity,
                $artifacts,
            );
        }
    }

    private function generateTemplatePartArtifact(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
        ArtifactCollectionInterface $artifacts,
    ): void {
        $resource = $node->resource();

        if ($resource === null) {
            return;
        }

        $rendering = $node->rendering()->value;
        $type = $node->type()->value();

        if (
            !in_array($rendering, ['search-form', 'comments'], true)
            && $node->destination() === null
            && !$this->isSupportedType($type)
        ) {
            $this->diagnoseUnknownType(
                $node,
                $templateIdentity,
                $type,
            );

            return;
        }

        $resourceId = $resource->value();
        $destination = in_array($rendering, ['search-form', 'comments'], true)
            ? $this->pathResolver->specialRenderingDestination($rendering)
            : $this->pathResolver->templatePartDestinationFromConfiguration(
                $type,
                $resourceId,
                $node->destination(),
            );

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
                    'role' => in_array($rendering, ['search-form', 'comments'], true)
                        ? $rendering
                        : 'template-part',
                ],
            ),
        );
    }

    private function isGeneratedTemplatePart(
        TemplateNode $node,
    ): bool {
        return in_array(
            $node->rendering()->value,
            ['template-part', 'search-form', 'comments'],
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
        TemplateIdentity $templateIdentity,
        string $type,
    ): void {
        $metadata = [
            'template' => $templateIdentity,
            'node' => $node,
            'resource' => $node->resource()?->value(),
            'type' => $type,
            'rendering' => $node->rendering()->value,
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
