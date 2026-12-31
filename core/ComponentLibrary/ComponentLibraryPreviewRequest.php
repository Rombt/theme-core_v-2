<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\ComponentLibrary;

use InvalidArgumentException;

final readonly class ComponentLibraryPreviewRequest
{
    public function __construct(
        public string $packageId,
        public string $libraryId,
        public string $blockId,
    ) {
        foreach (['packageId' => $packageId, 'libraryId' => $libraryId, 'blockId' => $blockId] as $name => $value) {
            if (trim($value) === '' || str_contains($value, '/') || str_contains($value, '\\\\')) {
                throw new InvalidArgumentException(sprintf('Preview %s must be a non-empty identifier.', $name));
            }
        }
    }
}
