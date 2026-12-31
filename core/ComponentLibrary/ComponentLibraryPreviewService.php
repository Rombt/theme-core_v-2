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
            $implementationPath = $this->resolveImplementationPath($package, $block);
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

    private function resolveImplementationPath(\Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface $package, BlockDescriptor $block): ?string
    {
        if ($block->node === null && $block->composition === null) {
            return null;
        }

        $resourceId = null;
        $loaded = (new ThemeConfigurationPackageLoaderFactory())->create()->load($package);

        if ($block->node !== null && $loaded->domains()->has(new DomainId('nodes'))) {
            $nodes = $loaded->domains()->get(new DomainId('nodes'))->configuration();
            if ($nodes instanceof NodesConfiguration) {
                $resourceId = $nodes->nodes()->find($block->node->value)?->resource();
            }
        } elseif ($block->composition !== null && $loaded->domains()->has(new DomainId('compositions'))) {
            $compositions = $loaded->domains()->get(new DomainId('compositions'))->configuration();
            if ($compositions instanceof CompositionsConfiguration) {
                $definition = $compositions->compositions()[$block->composition->value] ?? null;
                $resourceId = is_array($definition) && is_string($definition['resource'] ?? null)
                    ? $definition['resource']
                    : null;
            }
        }

        if ($resourceId === null) {
            return null;
        }

        $configuration = $package->configuration();
        $theme = $configuration['theme'] ?? null;
        $resourcePackage = is_array($theme) ? ($theme['resource_package'] ?? null) : null;
        $resourceRoot = (new ResourcePackagePathResolver())->resolve($package->path(), $resourcePackage);
        $architecture = RenderingArchitecture::fromPackage($package)->value;
        $path = (new ComponentResourcePathResolver())->representation($resourceRoot, $resourceId, $architecture);
        $resolvedRoot = realpath($resourceRoot);
        $resolvedPath = realpath($path);

        if (
            $resolvedRoot === false
            || $resolvedPath === false
            || !is_file($resolvedPath)
            || !$this->isWithin($resolvedPath, $resolvedRoot)
        ) {
            throw new ComponentLibraryPreviewException('The Block implementation resource is missing or outside the configured resource package.');
        }

        return $resolvedPath;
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
