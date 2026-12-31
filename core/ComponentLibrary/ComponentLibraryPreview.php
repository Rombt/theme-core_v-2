<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

interface ComponentLibraryPreview
{
    public function render(ComponentLibraryPreviewRequest $request): ComponentLibraryPreviewResult;

    public function readResource(
        ComponentLibraryPreviewRequest $request,
        string $resourceReference,
    ): ComponentLibraryPreviewResourceResult;

    public function readThemeResource(
        ComponentLibraryPreviewRequest $request,
        string $componentResourceId,
        string $resourcePath,
    ): ComponentLibraryPreviewResourceResult;
}
