<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\ComponentLibrary;

use Rombt\\ThemeCore\\ThemeConfiguration\\PackageId;

final readonly class ComponentLibraryRegistration
{
    public function __construct(
        public PackageId $packageId,
        public ComponentLibraryDescriptor $descriptor,
        public ?string $libraryRoot = null,
    ) {
    }

    public function identity(): string
    {
        return $this->packageId->value() . '/' . $this->descriptor->id->value;
    }
}
