<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

final readonly class ComponentLibraryPreviewResourceResult
{
    public function __construct(
        public string $content,
        public string $mimeType,
    ) {
    }
}
