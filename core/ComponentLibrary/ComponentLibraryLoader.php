<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use Rombt\ThemeCore\Resources\ComponentResourcePathResolver;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\ResourcePackagePathResolver;
use RuntimeException;
use Throwable;

final readonly class ComponentLibraryLoader
{
    public function __construct(
        private ResourcePackagePathResolver $resourcePackagePathResolver = new ResourcePackagePathResolver(),
    ) {
    }

    public function load(ThemePackageInterface $package, DomainCollection $domains): ComponentLibraryRegistry
    {
        $configuration = $package->configuration();
        $declarations = $configuration['component_libraries'] ?? [];
        if (!is_array($declarations) || !array_is_list($declarations)) {
            throw new RuntimeException(sprintf(
                'Package "%s" field [component_libraries] must be a list.',
                $package->id()->value(),
            ));
        }

        $counts = [];
        foreach ($declarations as $declaration) {
            if (is_array($declaration) && is_string($declaration['id'] ?? null)) {
                try {
                    $id = Identifier::fromString($declaration['id'])->value;
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                } catch (Throwable) {
                    // The declaration-specific diagnostic is produced below.
                }
            }
        }

        $registrations = [];
        $diagnostics = [];
        foreach ($declarations as $index => $declaration) {
            $context = sprintf('Package "%s" component_libraries[%d]', $package->id()->value(), $index);
            $libraryId = null;
            try {
                if (!is_array($declaration)) {
                    throw new RuntimeException('Declaration must be an array.');
                }
                if (array_diff(array_keys($declaration), ['id', 'path']) !== []) {
                    throw new RuntimeException('Declaration contains unknown fields.');
                }
                $id = $declaration['id'] ?? null;
                $path = $declaration['path'] ?? null;
                if (!is_string($id) || trim($id) === '' || !is_string($path) || trim($path) === '') {
                    throw new RuntimeException('Declaration requires non-empty string fields [id] and [path].');
                }
                $libraryId = Identifier::fromString($id)->value;
                if (($counts[$libraryId] ?? 0) > 1) {
                    throw new RuntimeException(sprintf('Duplicate Component Library ID "%s" in package.', $libraryId));
                }

                $descriptorPath = $this->resolveDescriptorPath($package->path(), $path, $context);
                $data = (static fn (string $file): mixed => require $file)($descriptorPath);
                if (!is_array($data)) {
                    throw new RuntimeException('Descriptor must return an array.');
                }
                $descriptor = ComponentLibraryDescriptor::fromArray($data);
                if ($descriptor->id->value !== $libraryId) {
                    throw new RuntimeException(sprintf(
                        'Declaration ID "%s" does not match descriptor ID "%s".',
                        $libraryId,
                        $descriptor->id->value,
                    ));
                }
                $libraryRoot = dirname($descriptorPath);
                $this->validatePhysicalStructure($descriptor, $libraryRoot);
                $descriptor = $this->loadPortableDefinitions($descriptor, $libraryRoot);
                $this->validateReferences($package, $domains, $descriptor, $libraryRoot);
                $registrations[] = new ComponentLibraryRegistration($package->id(), $descriptor, dirname($descriptorPath));
            } catch (Throwable $exception) {
                $diagnostics[] = new ComponentLibraryDiagnostic(
                    code: 'component_library_registration_failed',
                    message: $context . ': ' . $exception->getMessage(),
                    packageId: $package->id()->value(),
                    libraryId: $libraryId,
                );
            }
        }

        return new ComponentLibraryRegistry($registrations, $diagnostics);
    }

    private function resolveDescriptorPath(string $packagePath, string $relativePath, string $context): string
    {
        if (
            str_contains($relativePath, "\\")
            || str_starts_with($relativePath, '/')
            || preg_match('/\A[A-Za-z]:/', $relativePath) === 1
        ) {
            throw new RuntimeException('Descriptor path must be a package-relative POSIX path.');
        }
        foreach (explode('/', $relativePath) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Descriptor path contains an unsafe segment.');
            }
        }

        $root = realpath($packagePath);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Package root does not exist.');
        }
        $candidate = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if ($candidate === false || !is_file($candidate)) {
            throw new RuntimeException('Descriptor file was not found.');
        }
        if (!$this->isWithin($candidate, $root)) {
            throw new RuntimeException('Descriptor path resolves outside the package root.');
        }
        return $candidate;
    }

    /**
     * Enforce the physical Library → Category → Block hierarchy.
     *
     * Category directories are direct children of the library root. Each Block
     * directory is a direct child of the directory identified by category_id.
     */
    private function validatePhysicalStructure(
        ComponentLibraryDescriptor $descriptor,
        string $libraryRoot,
    ): void {
        $resolvedLibraryRoot = realpath($libraryRoot);
        if ($resolvedLibraryRoot === false || !is_dir($resolvedLibraryRoot)) {
            throw new RuntimeException('Component Library root does not exist.');
        }

        $categoryRoots = [];
        foreach ($descriptor->categories as $category) {
            $categoryId = $category->id->value;
            $categoryPath = $resolvedLibraryRoot . DIRECTORY_SEPARATOR . $categoryId;
            $resolvedCategoryPath = realpath($categoryPath);

            if ($resolvedCategoryPath === false || !is_dir($resolvedCategoryPath)) {
                throw new RuntimeException(sprintf(
                    'Category directory "%s" does not exist in this Component Library.',
                    $categoryId,
                ));
            }
            if (!$this->isWithin($resolvedCategoryPath, $resolvedLibraryRoot)) {
                throw new RuntimeException(sprintf(
                    'Category directory "%s" resolves outside the Component Library root.',
                    $categoryId,
                ));
            }

            $categoryRoots[$categoryId] = $resolvedCategoryPath;
        }

        foreach ($descriptor->blocks as $block) {
            $categoryId = $block->categoryId->value;
            $blockId = $block->id->value;
            $categoryRoot = $categoryRoots[$categoryId];
            $blockPath = $categoryRoot . DIRECTORY_SEPARATOR . $blockId;
            $resolvedBlockPath = realpath($blockPath);

            if ($resolvedBlockPath === false || !is_dir($resolvedBlockPath)) {
                throw new RuntimeException(sprintf(
                    'Block directory "%s/%s" does not exist in its declared Category "%s".',
                    $categoryId,
                    $blockId,
                    $categoryId,
                ));
            }
            if (!$this->isWithin($resolvedBlockPath, $categoryRoot)) {
                throw new RuntimeException(sprintf(
                    'Block directory "%s/%s" resolves outside its declared Category "%s".',
                    $categoryId,
                    $blockId,
                    $categoryId,
                ));
            }
        }
    }

    /**
     * Load optional portable Block manifests from each Block directory.
     *
     * Contract 2.0 descriptors remain valid without block.php. When present,
     * the manifest is validated and attached to the immutable catalog DTO.
     */
    private function loadPortableDefinitions(
        ComponentLibraryDescriptor $descriptor,
        string $libraryRoot,
    ): ComponentLibraryDescriptor {
        $definitions = [];

        foreach ($descriptor->blocks as $block) {
            $blockRoot = $libraryRoot
                . DIRECTORY_SEPARATOR . $block->categoryId->value
                . DIRECTORY_SEPARATOR . $block->id->value;
            $resolvedBlockRoot = realpath($blockRoot);
            if ($resolvedBlockRoot === false || !is_dir($resolvedBlockRoot)) {
                throw new RuntimeException(sprintf('Block directory "%s" does not exist.', $block->id->value));
            }

            $manifestCandidate = $resolvedBlockRoot . DIRECTORY_SEPARATOR . 'block.php';
            if (!file_exists($manifestCandidate) && !is_link($manifestCandidate)) {
                continue;
            }

            $manifestPath = realpath($manifestCandidate);
            if (
                $manifestPath === false
                || !is_file($manifestPath)
                || !$this->isWithin($manifestPath, $resolvedBlockRoot)
            ) {
                throw new RuntimeException(sprintf(
                    'Portable Block manifest for "%s" is missing or resolves outside its Block directory.',
                    $block->id->value,
                ));
            }

            $data = (static fn (string $file): mixed => require $file)($manifestPath);
            if (!is_array($data)) {
                throw new RuntimeException(sprintf(
                    'Portable Block manifest for "%s" must return an array.',
                    $block->id->value,
                ));
            }

            $definition = PortableBlockDescriptor::fromArray($data);
            if ($definition->id->value !== $block->id->value) {
                throw new RuntimeException(sprintf(
                    'Portable Block ID "%s" does not match catalog Block ID "%s".',
                    $definition->id->value,
                    $block->id->value,
                ));
            }

            foreach ($definition->resourceMap as $sourcePath) {
                $candidate = $resolvedBlockRoot . DIRECTORY_SEPARATOR
                    . str_replace('/', DIRECTORY_SEPARATOR, $sourcePath);
                $resolvedResource = realpath($candidate);
                if (
                    $resolvedResource === false
                    || !is_dir($resolvedResource)
                    || !$this->isWithin($resolvedResource, $resolvedBlockRoot)
                ) {
                    throw new RuntimeException(sprintf(
                        'Portable Block "%s" resource source "%s" is not a directory or resolves outside its Block directory.',
                        $block->id->value,
                        $sourcePath,
                    ));
                }
            }

            $definitions[$block->id->value] = $definition;
        }

        return $descriptor->withPortableDefinitions($definitions);
    }

    private function validateReferences(
        ThemePackageInterface $package,
        DomainCollection $domains,
        ComponentLibraryDescriptor $descriptor,
        string $libraryRoot,
    ): void {
        $nodesId = new DomainId('nodes');
        $compositionsId = new DomainId('compositions');
        $nodes = $domains->has($nodesId) ? $domains->get($nodesId)->configuration() : null;
        $compositions = $domains->has($compositionsId) ? $domains->get($compositionsId)->configuration() : null;

        foreach ($descriptor->blocks as $block) {
            if ($block->node !== null && (
                !$nodes instanceof NodesConfiguration
                || $nodes->nodes()->find($block->node->value) === null
            )) {
                throw new RuntimeException(sprintf(
                    'Block "%s" references unknown Node "%s".',
                    $block->id->value,
                    $block->node->value,
                ));
            }
            if ($block->composition !== null) {
                $definitions = $compositions instanceof CompositionsConfiguration ? $compositions->compositions() : [];
                if (!array_key_exists($block->composition->value, $definitions)) {
                    throw new RuntimeException(sprintf(
                        'Block "%s" references unknown Composition "%s".',
                        $block->id->value,
                        $block->composition->value,
                    ));
                }
            }
        }

        $libraryResourceIds = [];
        $themeResourceIds = [];
        foreach ($descriptor->blocks as $block) {
            foreach ($block->resources as $resource) {
                $libraryResourceIds[$resource->value] = true;
            }

            if ($block->node !== null && $nodes instanceof NodesConfiguration) {
                $node = $nodes->nodes()->find($block->node->value);
                $nodeResource = $node?->resource();
                if ($nodeResource !== null) {
                    $themeResourceIds[$nodeResource] = true;
                }
            }
        }

        if ($libraryResourceIds !== []) {
            $this->validateLibraryResources($libraryRoot, array_keys($libraryResourceIds));
        }

        if ($themeResourceIds !== []) {
            $theme = $package->configuration()['theme'] ?? null;
            $resourcePackage = is_array($theme) ? ($theme['resource_package'] ?? null) : null;
            $resourceRoot = $this->resourcePackagePathResolver->resolve($package->path(), $resourcePackage);

            foreach (array_keys($themeResourceIds) as $resourceId) {
                ComponentResourcePathResolver::validateResourceId($resourceId);
                $resourcePath = $resourceRoot . DIRECTORY_SEPARATOR . 'components'
                    . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $resourceId);
                if (!is_dir($resourcePath) || !$this->isWithinExistingPath($resourcePath, $resourceRoot)) {
                    throw new RuntimeException(sprintf(
                        'Referenced Component Resource "%s" does not exist in this package.',
                        $resourceId,
                    ));
                }
            }
        }
    }

    /**
     * Validate Block resources against the directory containing the library.php
     * descriptor. These files belong to the library catalog and are not theme
     * build resources.
     *
     * @param list<string> $resourceIds
     */
    private function validateLibraryResources(string $libraryRoot, array $resourceIds): void
    {
        $resolvedRoot = realpath($libraryRoot);
        if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
            throw new RuntimeException('Component Library root does not exist.');
        }

        foreach ($resourceIds as $resourceId) {
            ComponentResourcePathResolver::validateResourceId($resourceId);
            $candidate = $resolvedRoot . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $resourceId);
            $resolvedCandidate = realpath($candidate);

            if (
                $resolvedCandidate === false
                || (!is_file($resolvedCandidate) && !is_dir($resolvedCandidate))
            ) {
                throw new RuntimeException(sprintf(
                    'Referenced Component Library Resource "%s" does not exist in this library.',
                    $resourceId,
                ));
            }

            if (!$this->isWithin($resolvedCandidate, $resolvedRoot)) {
                throw new RuntimeException(sprintf(
                    'Component Library Resource "%s" resolves outside the library root.',
                    $resourceId,
                ));
            }
        }
    }

    private function isWithinExistingPath(string $path, string $root): bool
    {
        $resolvedRoot = realpath($root);
        $resolvedPath = realpath($path);
        return $resolvedRoot !== false && $resolvedPath !== false && $this->isWithin($resolvedPath, $resolvedRoot);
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
