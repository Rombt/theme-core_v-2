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

final readonly class BlockTemplateNodeMaterializer implements TemplateNodeMaterializerInterface
{
    private string $resourcePackage;

    private DiagnosticsService $diagnostics;

    private bool $strict;

    public function __construct(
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
    }

    public function materialize(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
        bool $isRoot = false,
    ): TemplateMaterializationResult {
        if ($node->resourceSkipped()) {
            return new TemplateMaterializationResult('');
        }

        if ($node->rendering() === null && $node->resource() === null) {
            return new TemplateMaterializationResult('');
        }

        if ($this->isTemplatePartReference($node)) {
            return $this->materializeTemplatePartReference($node);
        }

        if ($node->resource() !== null) {
            return $this->materializeResourceNode(
                $node,
                $templateIdentity,
            );
        }

        return $this->materializeStructuralNode(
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

        return $this->materializeResourceNode(
            $node,
            $templateIdentity,
        );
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

        return new TemplateMaterializationResult(
            TemplateSlotMaterializer::materialize(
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
                'block',
                $this->strict,
            ),
        );
    }

    private function materializeStructuralNode(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): TemplateMaterializationResult {
        $this->diagnose(
            DiagnosticLevel::ERROR,
            'Template node does not contain a resource.',
            [
                'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                'node' => TemplateDiagnosticData::node($node),
                'resource' => null,
            ],
        );

        $content = '';

        foreach ($node->children() as $child) {
            $content .= $this->materialize(
                $child,
                $templateIdentity,
            )->content();
        }

        return new TemplateMaterializationResult($content);
    }

    private function readResource(
        TemplateNode $node,
        TemplateIdentity $templateIdentity,
    ): ?string {
        $resource = $node->resource();

        if ($resource === null) {
            return null;
        }

        $path = $this->resourcePath(
            $resource->value(),
        );

        if (!is_file($path)) {
            $this->diagnose(
                DiagnosticLevel::ERROR,
                sprintf(
                    'Block template resource "%s" was not found.',
                    $path,
                ),
                [
                    'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                    'node' => TemplateDiagnosticData::node($node),
                    'resource' => $resource->value(),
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
                    'Unable to read Block template resource "%s".',
                    $path,
                ),
                [
                    'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                    'node' => TemplateDiagnosticData::node($node),
                    'resource' => $resource->value(),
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
            'block',
        );
    }

    private function isTemplatePartReference(
        TemplateNode $node,
    ): bool {
        return in_array(
            $node->rendering()?->value,
            [
                'header',
                'footer',
                'sidebar',
                'template-part',
            ],
            true,
        );
    }

    private function materializeTemplatePartReference(
        TemplateNode $node,
    ): TemplateMaterializationResult {
        $resource = $node->resource();

        if ($resource === null) {
            return new TemplateMaterializationResult('');
        }

        return new TemplateMaterializationResult(
            sprintf(
                '<!-- wp:template-part {"slug":"%s"} /-->',
                $this->normalizeSlug(
                    $resource->value(),
                ),
            ),
        );
    }

    private function normalizeSlug(
        string $value,
    ): string {
        return str_replace(
            '_',
            '-',
            trim($value),
        );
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
