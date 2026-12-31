<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\ComponentLibrary;

final readonly class ComponentLibraryPreviewResult
{
    public function __construct(public string $html)
    {
    }
}
