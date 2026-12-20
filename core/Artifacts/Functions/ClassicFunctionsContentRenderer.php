<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\Functions;

use LogicException;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\Functions\Contracts\FunctionsContentRendererInterface;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionDeclaration;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionRequirement;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\Resource;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionsInterface;
use Rombt\ThemeCore\ThemeConfiguration\ResourcePackagePathResolver;
use Rombt\ThemeCore\Resources\ComponentResourcePathResolver;
use Rombt\ThemeCore\Resources\AssetResourcePathResolver;

final readonly class ClassicFunctionsContentRenderer implements FunctionsContentRendererInterface
{
    private string $resourcePackage;

    private DiagnosticsService $diagnostics;

    public function __construct(
        private Application $app,
        string $packagePath,
    )
    {
        $context = $app->getContext();

        $configuration = $context->get(
            ApplicationContextKeys::CONFIGURATION,
        );

        $this->resourcePackage = (new ResourcePackagePathResolver())->resolve(
            $packagePath,
            $configuration->get('theme.resource_package'),
        );

        $this->diagnostics = $context->get(
            ApplicationContextKeys::DIAGNOSTICS,
        );
    }

    public function render(FunctionsInterface $functions): string
    {
        $items = $this->collectItems($functions);

        usort(
            $items,
            static fn(array $a, array $b): int =>
                $a['order'] <=> $b['order'],
        );

        $contents = [];

        foreach ($items as $item) {
            $content = $this->readResource(
                $item['resource'],
                $item['resourceType'],
            );

            if ($content === null || trim($content) === '') {
                continue;
            }

            $contents[] = $this->normalizeResourceContent($content);
        }

        $demoImportBootstrap = <<<'PHP'
$themeCoreOCDIIntegration = __DIR__ . '/ocdi/ocdi-integration.php';
if (is_readable($themeCoreOCDIIntegration)) {
    require_once $themeCoreOCDIIntegration;
}
unset($themeCoreOCDIIntegration);
PHP;

        if ($contents === []) {
            return "<?php\n\n" . $demoImportBootstrap . "\n";
        }

        return "<?php\n\n"
            . implode("\n\n", $contents)
            . "\n\n"
            . $demoImportBootstrap
            . "\n";
    }

    /**
     * @return array<int, array{
     *     resource: Resource,
     *     resourceType: string,
     *     order: int
     * }>
     */
    private function collectItems(FunctionsInterface $functions): array
    {
        $items = [];

        foreach ($functions->declarations() as $declaration) {
            $configuration = $declaration->configuration();
            $resource = $declaration->resource();

            if ($resource === null) {
                continue;
            }

            $items[] = [
                'resource' => $resource,
                'resourceType' => 'functions',
                'order' => (int) ($configuration['order'] ?? 0),
            ];
        }

        foreach ($functions->requirements() as $requirement) {
            $resource = $requirement->resource();

            $items[] = [
                'resource' => $resource,
                'resourceType' => $this->resolveRequirementResourceType($resource),
                'order' => $requirement->order(),
            ];
        }

        return $items;
    }

    private function resolveRequirementResourceType(Resource $resource): string
    {
        if (str_starts_with($resource->value(), 'assets/')) {
            return 'assets';
        }

        return 'components';
    }

    private function readResource(
        Resource $resource,
        string $resourceType,
    ): ?string {
        $resourceId = $resource->value();

        $path = $this->resolveResourcePath(
            $resource,
            $resourceType,
        );

        if (!is_file($path)) {
            $this->diagnose(
                sprintf(
                    'Classic function resource "%s" was not found.',
                    $path,
                ),
                [
                    'resource' => $resourceId,
                    'resourceType' => $resourceType,
                    'architecture' => 'classic',
                    'path' => $path,
                ],
            );

            return null;
        }

        $content = file_get_contents($path);

        if ($content === false) {
            $this->diagnose(
                sprintf(
                    'Unable to read Classic function resource "%s".',
                    $path,
                ),
                [
                    'resource' => $resourceId,
                    'resourceType' => $resourceType,
                    'architecture' => 'classic',
                    'path' => $path,
                ],
            );

            return null;
        }

        return $content;
    }

    private function resolveResourcePath(
        Resource $resource,
        string $resourceType,
    ): string {
        $resourceId = $resource->value();

        return match ($resourceType) {
            'functions' => $this->functionsResourcePath($resourceId),
            'components' => $this->componentResourcePath($resourceId),
            'assets' => $this->assetResourcePath($resourceId),
            default => throw new LogicException(
                sprintf(
                    'Unknown function resource type "%s".',
                    $resourceType,
                ),
            ),
        };
    }

    private function functionsResourcePath(string $resourceId): string
    {
        return
            rtrim($this->resourcePackage, '/\\')
            . DIRECTORY_SEPARATOR
            . 'functions'
            . DIRECTORY_SEPARATOR
            . $resourceId
            . DIRECTORY_SEPARATOR
            . $resourceId . '.classic.php';
    }

    private function componentResourcePath(string $resourceId): string
    {
        return (new ComponentResourcePathResolver())->functionImplementation(
            $this->resourcePackage,
            $resourceId,
            'classic',
        );
    }

    private function assetResourcePath(string $resourceId): string
    {
        return (new AssetResourcePathResolver())->resolve(
            $this->resourcePackage,
            $resourceId,
            'classic',
            'function.classic.php',
        );
    }

    private function normalizeResourceContent(string $content): string
    {
        $content = trim($content);

        if ($content === '') {
            return '';
        }

        if (str_starts_with($content, '<?php')) {
            $content = substr($content, 5);
        }

        return trim($content);
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function diagnose(
        string $message,
        array $metadata = [],
    ): void {
        $this->diagnostics->create(
            level: DiagnosticLevel::ERROR,
            message: $message,
            context: new DiagnosticContext($metadata),
            metadata: $metadata,
        );
    }
}
