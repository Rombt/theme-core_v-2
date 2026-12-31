<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\ComponentLibrary;

use Rombt\\ThemeCore\\Composition\\Contracts\\ServiceComposerInterface;
use Rombt\\ThemeCore\\ThemeConfiguration\\PackageId;
use Rombt\\ThemeCore\\ThemeConfiguration\\Contracts\\PackageRegistryInterface;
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
                $resourcePaths,
            ));

            return new ComponentLibraryPreviewResult($html);
        } catch (ComponentLibraryPreviewException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new ComponentLibraryPreviewException('The Block Preview could not be rendered.', 0, $exception);
        }
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');
        if (DIRECTORY_SEPARATOR === '\\\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
