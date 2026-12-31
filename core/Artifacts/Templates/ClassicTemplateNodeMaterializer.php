<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\Templates;

use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\ThemeConfiguration\ResourcePackagePathResolver;
use Rombt\ThemeCore\ThemeConfiguration\BuildStrictModeResolver;
use Rombt\ThemeCore\Resources\ComponentResourcePathResolver;
use Rombt\ThemeCore\Artifacts\Templates\Contracts\TemplateNodeMaterializerInterface;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateIdentity;
use Rombt\ThemeCore\Contracts\Logging\LoggerInterface;

final readonly class ClassicTemplateNodeMaterializer implements TemplateNodeMaterializerInterface
{
    private string $resourcePackage;

    private DiagnosticsService $diagnostics;

    private bool $strict;
    private LoggerInterface $logger;

    public function __construct(
        private ClassicTemplatePathResolver $pathResolver,
        ?Application $app,
        string $packagePath,
    ) {
        $context = $app->getContext();

        $configuration = $context->get(
            ApplicationContextKeys::CONFIGURATION,
        );

        $this->strict = (new BuildStrictModeResolver())->resolve($packagePath);

        $this->resourcePackage = (new ResourcePackagePathResolver())->resolve(
            $packagePath,
            $configuration->get('theme.resource_package'),
        );

        $this->diagnostics = $context->get(
            ApplicationContextKeys::DIAGNOSTICS,
        );

        $this->logger = $context->get(
            ApplicationContextKeys::LOGGER,
        );
    }

    public function materialize(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        if ($node->resourceSkipped()) {
            return new TemplateMaterializationResult('');
        }

        return $this->materializeChild(
            $node,
            $templateIdentity,
        );
    }

    public function materializeTemplatePart(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        if ($node->resourceSkipped()) {
            return new TemplateMaterializationResult('');
        }

        if ($node->resource() === null) {
            return $this->materializationError(
                $node,
                $templateIdentity,
                'Template-part artifact requires a Resource.',
            );
        }

        return $this->materializeResourceContent(
            $node,
            $templateIdentity,
        );
    }

    public function materializeTemplateRoot(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        if ($node->resourceSkipped()) {
            return new TemplateMaterializationResult('');
        }

        $resource = $node->resource();

        if ($resource === null) {
            if ($node->rendering()?->value === 'template') {
                return $this->materializeStructuralRoot(
                    $node,
                    $templateIdentity,
                );
            }

            return $this->materializationError(
                $node,
                $templateIdentity,
                'Template root artifact requires a Resource unless it is a structural template root.',
            );
        }

        $content = $this->readResource(
            $node,
            $templateIdentity,
        );

        if ($content === null) {
            return new TemplateMaterializationResult('');
        }

        $content = TemplateSlotMaterializer::materialize(
            $content,
            $node->children(),
            fn (TemplateNode $child): TemplateMaterializationResult => $this->materialize(
                $child,
                $templateIdentity,
            ),
            function (DiagnosticLevel $level, string $message, array $metadata): void {
                $this->diagnose(
                    $level,
                    $message,
                    $metadata,
                );
            },
            $templateIdentity,
            $node,
            'classic',
            $this->strict,
        );

        return new TemplateMaterializationResult($content);
    }

    private function materializeResourceContent(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        $content = $this->readResource(
            $node,
            $templateIdentity,
        );

        if ($content === null) {
            return new TemplateMaterializationResult('');
        }

        $content = TemplateSlotMaterializer::materialize(
            $content,
            $node->children(),
            fn (TemplateNode $child): TemplateMaterializationResult => $this->materialize(
                $child,
                $templateIdentity,
            ),
            function (DiagnosticLevel $level, string $message, array $metadata): void {
                $this->diagnose(
                    $level,
                    $message,
                    $metadata,
                );
            },
            $templateIdentity,
            $node,
            'classic',
            $this->strict,
        );

        return new TemplateMaterializationResult($content);
    }

    /**
     * Materializes a Resource-less root Template by concatenating its children.
     *
     * Structural roots do not own a Resource, so their children cannot be
     * assigned to slots. Each child is materialized independently in
     * declaration order.
     */
    private function materializeStructuralRoot(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        $contents = [];

        foreach ($node->children() as $child) {
            if ($child->slot() !== null) {
                $this->materializationError(
                    $child,
                    $templateIdentity,
                    'Structural template root children must not declare a slot.',
                );

                continue;
            }

            $content = $this->materialize(
                $child,
                $templateIdentity,
            )->content();

            if ($content !== '') {
                $contents[] = $content;
            }
        }

        return new TemplateMaterializationResult(
            implode("\n\n", $contents),
        );
    }

    /**
     * Materializes a child according to the child's Rendering.
     *
     * The parent does not decide how the child is represented.
     */
    private function materializeChild(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        if ($node->resourceSkipped()) {
            return new TemplateMaterializationResult('');
        }

        if ($node->rendering() === null && $node->resource() === null) {
            return new TemplateMaterializationResult('');
        }

        $rendering = $node->rendering();

        if ($rendering === null) {
            return $this->materializationError(
                $node,
                $templateIdentity,
                'Template node has no Rendering.',
            );
        }

        switch ($rendering->value) {
            case 'inline':
                return $this->materializeResourceNode(
                    $node,
                    $templateIdentity,
                );

            case 'header':
                return new TemplateMaterializationResult(
                    '<?php get_header(); ?>',
                );

            case 'footer':
                return new TemplateMaterializationResult(
                    '<?php get_footer(); ?>' . "\n",
                );

            case 'sidebar':
                return new TemplateMaterializationResult(
                    '<?php get_sidebar(); ?>',
                );

            case 'search-form':
                return new TemplateMaterializationResult(
                    '<?php get_search_form(); ?>',
                );

            case 'comments':
                return new TemplateMaterializationResult(
                    '<?php comments_template(); ?>',
                );

            case 'template-part':
                return $this->materializeTemplatePartReference(
                    $node,
                    $templateIdentity,
                );

            default:
                return $this->materializationError(
                    $node,
                    $templateIdentity,
                    sprintf(
                        'Unsupported Classic rendering "%s".',
                        $rendering->value,
                    ),
                );
        }
    }

    private function materializeResourceNode(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        $content = $this->readResource(
            $node,
            $templateIdentity,
        );

        if ($content === null) {
            return new TemplateMaterializationResult('');
        }

        $content = TemplateSlotMaterializer::materialize(
            $content,
            $node->children(),
            fn (TemplateNode $child): TemplateMaterializationResult => $this->materialize(
                $child,
                $templateIdentity,
            ),
            function (DiagnosticLevel $level, string $message, array $metadata): void {
                $this->diagnose(
                    $level,
                    $message,
                    $metadata,
                );
            },
            $templateIdentity,
            $node,
            'classic',
            $this->strict,
        );

        return new TemplateMaterializationResult($content);
    }

    private function materializeTemplatePartReference(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        $resource = $node->resource();

        if ($resource === null) {
            return $this->materializationError(
                $node,
                $templateIdentity,
                'Template-part reference requires a Resource.',
            );
        }

        $type = $node->type()->value();

        try {
            if ($node->hasInstanceOverrides()) {
                $destination = $this->pathResolver->templatePartInstanceDestination(
                    $type,
                    $templateIdentity->value(),
                    $node->instancePath(),
                );
                $slug = $this->pathResolver->templatePartSlugFromDestination($destination);
            } else {
                $slug = $node->destination() !== null
                    ? $this->pathResolver->templatePartSlugFromDestination($node->destination())
                    : $this->pathResolver->templatePartSlug($type, $resource->value());
            }
        } catch (\InvalidArgumentException $exception) {
            return $this->materializationError(
                $node,
                $templateIdentity,
                $exception->getMessage(),
            );
        }

        return new TemplateMaterializationResult(
            sprintf(
                '<?php get_template_part(%s); ?>',
                var_export(
                    $slug,
                    true,
                ),
            ),
        );
    }

    private function readResource(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): ?string {
        $resource = $node->resource();

        if ($resource === null) {
            $this->diagnose(
                DiagnosticLevel::ERROR,
                'Template node does not contain a Resource.',
                [
                    'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                    'node' => TemplateDiagnosticData::node($node),
                    'resource' => null,
                    'architecture' => 'classic',
                ],
            );

            return null;
        }

        $path = $this->resourcePath(
            $resource->value(),
        );

        if (!is_file($path)) {
            $this->diagnose(
                DiagnosticLevel::ERROR,
                sprintf(
                    'Classic template Resource "%s" was not found.',
                    $path,
                ),
                [
                    'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                    'node' => TemplateDiagnosticData::node($node),
                    'resource' => $resource->value(),
                    'architecture' => 'classic',
                    'path' => $path,
                ],
            );

            return null;
        }

        $content = file_get_contents($path);

        if ($content === false) {
            $this->diagnose(
                DiagnosticLevel::ERROR,
                sprintf(
                    'Unable to read Classic template Resource "%s".',
                    $path,
                ),
                [
                    'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                    'node' => TemplateDiagnosticData::node($node),
                    'resource' => $resource->value(),
                    'architecture' => 'classic',
                    'path' => $path,
                ],
            );

            return null;
        }

        return $content;
    }

    private function resourcePath(
        string $resourceId,
    ): string {
        return (new ComponentResourcePathResolver())->representation(
            $this->resourcePackage,
            $resourceId,
            'classic',
        );
    }


    private function materializationError(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
        string $message,
    ): TemplateMaterializationResult {
        $this->diagnose(
            DiagnosticLevel::ERROR,
            $message,
            [
                'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                'node' => TemplateDiagnosticData::node($node),
                'resource' => $node->resource()?->value(),
                'rendering' => $node->rendering()?->value,
                'architecture' => 'classic',
            ],
        );

        return new TemplateMaterializationResult('');
    }


    /**
     * @param array<string, mixed> $metadata
     */
    private function diagnose(
        DiagnosticLevel $level,
        string $message,
        array $metadata = [],
    ): void {
        $context = new DiagnosticContext($metadata);

        $this->diagnostics->create(
            level: $level,
            message: $message,
            context: $context,
            metadata: $metadata,
        );
    }
}
