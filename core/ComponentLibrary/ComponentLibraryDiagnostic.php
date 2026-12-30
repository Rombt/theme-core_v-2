<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

final readonly class ComponentLibraryDiagnostic
{
    public function __construct(
        public string $code,
        public string $message,
        public string $packageId,
        public ?string $libraryId = null,
    ) {
    }
}
