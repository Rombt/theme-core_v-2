<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

final readonly class ComponentLibraryPreviewContext
{
    /**
     * @param list<string> $resourcePaths Absolute paths resolved and confined to the library root.
     */
    public function __construct(
        public ComponentLibraryRegistration $library,
        public BlockDescriptor $block,
        public string $packageRoot,
        public string $libraryRoot,
        public string $blockRoot,
        public ?string $implementationPath,
        public array $resourcePaths,
        public ?\Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTree $templateTree = null,
        public array $themeResourcePaths = [],
        public string $architecture = 'classic',
        public array $themeFunctionPaths = [],
    ) {
    }
}
