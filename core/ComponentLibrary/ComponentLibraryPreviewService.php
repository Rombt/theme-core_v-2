<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use Rombt\ThemeCore\Composition\Contracts\ServiceComposerInterface;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackageLoaderFactory;
use Rombt\ThemeCore\ThemeConfiguration\ResourcePackagePathResolver;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsConfiguration;
use Rombt\ThemeCore\Resources\ComponentResourcePathResolver;
use Rombt\ThemeCore\Platform\RenderingArchitecture;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollectionBuilder;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTree;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTreeBuilder;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateNodeType;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\Resource as TemplateResource;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\NodeFunctionDefinitionCollection;
use Rombt\ThemeCore\ThemeIR\FunctionDefinition;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\PackageRegistryInterface;
use Throwable;

final readonly class ComponentLibraryPreviewService implements ComponentLibraryPreview
{
    public function __construct(
        private ComponentLibraryCatalog $catalog,
        private PackageRegistryInterface $packages,
        private ServiceComposerInterface $services,
        private ComponentLibraryPreviewResourceResolver $resources = new ComponentLibraryPreviewResourceResolver(),
    ) {
    }

    public function render(ComponentLibraryPreviewRequest $request): ComponentLibraryPreviewResult
    {
        $library = $this->catalog->find($request->packageId, $request->libraryId);
        if ($library === null) {
            throw new ComponentLibraryPreviewException('The requested Component Library is not registered.');
        }

        $block = null;
        foreach ($library->descriptor->blocks as $candidate) {
            if ($candidate->id->value === $request->blockId) {
                $block = $candidate;
                break;
            }
        }
        if (!$block instanceof BlockDescriptor) {
            throw new ComponentLibraryPreviewException('The requested Block is not registered in this Component Library.');
        }

        $libraryRoot = $library->libraryRoot !== null ? realpath($library->libraryRoot) : false;
        if ($libraryRoot === false || !is_dir($libraryRoot)) {
            throw new ComponentLibraryPreviewException('The Component Library root is unavailable.');
        }

        try {
            $package = $this->packages->get(new PackageId($request->packageId));
            $packageRoot = realpath($package->path());
            $blockCandidate = $libraryRoot . DIRECTORY_SEPARATOR . $block->categoryId->value
                . DIRECTORY_SEPARATOR . $block->id->value;
            $blockRoot = realpath($blockCandidate);

            if (
                $packageRoot === false
                || !is_dir($packageRoot)
                || $blockRoot === false
                || !$this->isWithin($blockRoot, $libraryRoot)
            ) {
                throw new ComponentLibraryPreviewException('The selected Block directory is unavailable.');
            }

            $resourcePaths = $this->resources->resolve($libraryRoot, $blockRoot, $block->resources);
            [$templateTree, $themeResourcePaths, $architecture, $themeFunctionPaths] = $this->resolveTemplateStructure($package, $block);
            $rootResourceId = $templateTree?->roots()[0]->resource()?->value();
            $implementationPath = $rootResourceId !== null ? ($themeResourcePaths[$rootResourceId] ?? null) : null;
            $adapter = $this->services->get(ComponentLibraryPreviewExecutionAdapter::class);
            if (!$adapter instanceof ComponentLibraryPreviewExecutionAdapter) {
                throw new ComponentLibraryPreviewException('The WordPress Preview execution adapter is unavailable.');
            }

            $html = $adapter->render(new ComponentLibraryPreviewContext(
                $library,
                $block,
                $packageRoot,
                $libraryRoot,
                $blockRoot,
                $implementationPath,
                $resourcePaths,
                $templateTree,
                $themeResourcePaths,
                $architecture,
                $themeFunctionPaths,
            ));

            return new ComponentLibraryPreviewResult($html);
        } catch (ComponentLibraryPreviewException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new ComponentLibraryPreviewException('The Block Preview could not be rendered.', 0, $exception);
        }
    }

    public function readResource(
        ComponentLibraryPreviewRequest $request,
        string $resourceReference,
    ): ComponentLibraryPreviewResourceResult {
        $library = $this->catalog->find($request->packageId, $request->libraryId);
        if ($library === null || $library->libraryRoot === null) {
            throw new ComponentLibraryPreviewException('The requested Component Library is not registered.');
        }

        $block = null;
        foreach ($library->descriptor->blocks as $candidate) {
            if ($candidate->id->value === $request->blockId) {
                $block = $candidate;
                break;
            }
        }
        if (!$block instanceof BlockDescriptor) {
            throw new ComponentLibraryPreviewException('The requested Block is not registered in this Component Library.');
        }

        try {
            $reference = ResourceReference::fromString($resourceReference);
            $root = realpath($library->libraryRoot);
            $blockRoot = $root === false ? false : realpath(
                $root . DIRECTORY_SEPARATOR . $block->categoryId->value . DIRECTORY_SEPARATOR . $block->id->value,
            );
            if ($root === false || $blockRoot === false) {
                throw new ComponentLibraryPreviewException('The selected Block directory is unavailable.');
            }

            $allowed = false;
            foreach ($block->resources as $declared) {
                if ($reference->value === $declared->value) {
                    $allowed = true;
                    break;
                }
                if (str_starts_with($reference->value, $declared->value . '/')) {
                    $declaredPath = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $declared->value));
                    if ($declaredPath !== false && is_dir($declaredPath)) {
                        $allowed = true;
                        break;
                    }
                }
            }
            if (!$allowed) {
                throw new ComponentLibraryPreviewException('The requested resource is not declared for this Block.');
            }

            $paths = $this->resources->resolve($root, $blockRoot, [$reference]);
            $path = $paths[0] ?? '';
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                throw new ComponentLibraryPreviewException('The requested Preview resource is unavailable.');
            }

            $content = file_get_contents($path);
            if (!is_string($content)) {
                throw new ComponentLibraryPreviewException('The requested Preview resource could not be read.');
            }

            $mimeType = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'css' => 'text/css; charset=UTF-8',
                'js' => 'application/javascript; charset=UTF-8',
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'woff' => 'font/woff',
                'woff2' => 'font/woff2',
                'ttf' => 'font/ttf',
                'otf' => 'font/otf',
                default => function_exists('mime_content_type')
                    ? (mime_content_type($path) ?: 'application/octet-stream')
                    : 'application/octet-stream',
            };

            return new ComponentLibraryPreviewResourceResult($content, $mimeType);
        } catch (ComponentLibraryPreviewException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new ComponentLibraryPreviewException('The requested Preview resource is invalid.', 0, $exception);
        }
    }

    /**
     * @return array{?TemplateTree, array<string, string>, string, array<string, string>}
     */
    public function readThemeResource(
        ComponentLibraryPreviewRequest $request,
        string $componentResourceId,
        string $resourcePath,
    ): ComponentLibraryPreviewResourceResult {
        $library = $this->catalog->find($request->packageId, $request->libraryId);
        if ($library === null) {
            throw new ComponentLibraryPreviewException('The requested Component Library is not registered.');
        }

        $block = null;
        foreach ($library->descriptor->blocks as $candidate) {
            if ($candidate->id->value === $request->blockId) {
                $block = $candidate;
                break;
            }
        }
        if (!$block instanceof BlockDescriptor) {
            throw new ComponentLibraryPreviewException('The requested Block is not registered in this Component Library.');
        }

        try {
            $package = $this->packages->get(new PackageId($request->packageId));
            [, $themeResourcePaths] = $this->resolveThemeStructureForResource($package, $block);
            $resourceRoot = $themeResourcePaths[$componentResourceId] ?? null;
            if (!is_string($resourceRoot)) {
                throw new ComponentLibraryPreviewException('The requested Theme Resource is not part of this Block Preview.');
            }

            $relative = ResourceReference::fromString($resourcePath);
            $base = realpath(dirname($resourceRoot));
            $path = $base === false
                ? false
                : realpath($base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative->value));

            if (
                $base === false
                || $path === false
                || !is_file($path)
                || !$this->isWithin($path, $base)
            ) {
                throw new ComponentLibraryPreviewException('The requested Theme Resource file is unavailable.');
            }

            $content = file_get_contents($path);
            if (!is_string($content)) {
                throw new ComponentLibraryPreviewException('The requested Theme Resource file could not be read.');
            }

            return new ComponentLibraryPreviewResourceResult($content, $this->mimeType($path));
        } catch (ComponentLibraryPreviewException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new ComponentLibraryPreviewException('The requested Theme Resource is invalid.', 0, $exception);
        }
    }

    /**
     * @return array{?TemplateTree, array<string, string>}
     */
    private function resolveThemeStructureForResource(
        \Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface $package,
        BlockDescriptor $block,
    ): array {
        [$tree, $paths] = $this->resolveTemplateStructure($package, $block);

        return [$tree, $paths];
    }

    private function mimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'css' => 'text/css; charset=UTF-8',
            'js' => 'application/javascript; charset=UTF-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            default => function_exists('mime_content_type')
                ? (mime_content_type($path) ?: 'application/octet-stream')
                : 'application/octet-stream',
        };
    }

    private function resolveTemplateStructure(
        \Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface $package,
        BlockDescriptor $block,
    ): array {
        if ($block->node === null && $block->composition === null) {
            return [null, [], RenderingArchitecture::fromPackage($package)->value, []];
        }

        $loaded = (new ThemeConfigurationPackageLoaderFactory())->create()->load($package);
        $nodesComponent = new NodesComponent(new NodeCollection());
        $compositionsComponent = new CompositionsComponent(new CompositionCollection());

        if ($loaded->domains()->has(new DomainId('nodes'))) {
            $nodesComponent = (new NodesComponentBuilder())
                ->build($loaded->domains()->get(new DomainId('nodes')))
                ->component();
        }
        if ($loaded->domains()->has(new DomainId('compositions'))) {
            $compositionsComponent = (new CompositionsComponentBuilder(new CompositionCollectionBuilder()))
                ->build($loaded->domains()->get(new DomainId('compositions')))
                ->component();
        }

        if (!$nodesComponent instanceof NodesComponent || !$compositionsComponent instanceof CompositionsComponent) {
            throw new ComponentLibraryPreviewException('The package structural domains could not be resolved.');
        }

        $functionDefinitions = [];
        foreach ($nodesComponent->nodes() as $node) {
            $function = $node->function();
            if ($function === null || $node->resource() === null) {
                continue;
            }

            $functionDefinitions[$node->id()] = new FunctionDefinition(
                enabled: $function->enabled(),
                resource: new \Rombt\ThemeCore\ThemeIR\Domains\Functions\Resource($node->resource()),
                order: $function->order(),
            );
        }

        $treeBuilder = new TemplateTreeBuilder(
            nodes: $nodesComponent->nodes(),
            compositions: $compositionsComponent->compositions(),
            functionDefinitions: new NodeFunctionDefinitionCollection($functionDefinitions),
        );

        if ($block->composition !== null) {
            $composition = $compositionsComponent->compositions()->find($block->composition->value);
            if ($composition === null) {
                throw new ComponentLibraryPreviewException('The Block references an unknown Composition.');
            }
            $tree = $treeBuilder->build($composition);
        } else {
            $node = $nodesComponent->nodes()->find($block->node->value);
            if ($node === null) {
                throw new ComponentLibraryPreviewException('The Block references an unknown Node.');
            }

            $tree = new TemplateTree([
                new TemplateNode(
                    id: $node->id(),
                    nodeId: $node->id(),
                    compositionId: null,
                    type: new TemplateNodeType($node->type()->name()),
                    resource: $node->resource() !== null ? new TemplateResource($node->resource()) : null,
                    function: $functionDefinitions[$node->id()] ?? null,
                    rendering: $node->rendering(),
                    slot: null,
                    resourceSkipped: $node->resourceSkipped(),
                    instancePath: [$node->id()],
                ),
            ]);
        }

        $architecture = RenderingArchitecture::fromPackage($package)->value;
        $configuration = $package->configuration();
        $theme = $configuration['theme'] ?? null;
        $resourcePackage = is_array($theme) ? ($theme['resource_package'] ?? null) : null;
        $resourceRoot = (new ResourcePackagePathResolver())->resolve($package->path(), $resourcePackage);
        $resolvedRoot = realpath($resourceRoot);
        if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
            throw new ComponentLibraryPreviewException('The configured theme Resource package is unavailable.');
        }

        $paths = [];
        $functionPaths = [];
        $collect = function (TemplateNode $node) use (&$collect, &$paths, &$functionPaths, $resolvedRoot, $architecture): void {
            $rendering = $node->rendering()?->value;
            $resourceIsRendered = !in_array($rendering, [
                'header',
                'footer',
                'sidebar',
                'search-form',
                'template-part',
                'comments',
            ], true);

            if ($node->resource() !== null && !$node->resourceSkipped() && $resourceIsRendered) {
                $resourceId = $node->resource()->value();
                $candidate = (new ComponentResourcePathResolver())->representation(
                    $resolvedRoot,
                    $resourceId,
                    $architecture,
                );
                $resolved = realpath($candidate);
                if (
                    $resolved === false
                    || !is_file($resolved)
                    || !$this->isWithin($resolved, $resolvedRoot)
                ) {
                    throw new ComponentLibraryPreviewException(sprintf(
                        'Theme Resource "%s" is missing or outside the configured Resource package.',
                        $resourceId,
                    ));
                }
                $paths[$resourceId] = $resolved;
            }

            if (
                $node->function() !== null
                && $node->function()->enabled()
                && $node->nodeId() !== null
                && $node->resource() !== null
            ) {
                $functionId = $node->resource();
                $functionCandidate = (new ComponentResourcePathResolver())->functionImplementation(
                    $resolvedRoot,
                    $functionId,
                    $architecture,
                );
                $functionPath = realpath($functionCandidate);
                if (
                    $functionPath === false
                    || !is_file($functionPath)
                    || !$this->isWithin($functionPath, $resolvedRoot)
                ) {
                    throw new ComponentLibraryPreviewException(sprintf(
                        'Theme Function Resource "%s" is missing or outside the configured Resource package.',
                        $functionId,
                    ));
                }
                $functionPaths[$node->nodeId()] = $functionPath;
            }

            foreach ($node->children() as $child) {
                $collect($child);
            }
        };

        foreach ($tree->roots() as $root) {
            $collect($root);
        }

        return [$tree, $paths, $architecture, $functionPaths];
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
