<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

interface ComponentLibraryCatalog
{
    /** @return list<ComponentLibraryRegistration> */
    public function all(): array;

    public function find(string $packageId, string $libraryId): ?ComponentLibraryRegistration;

    /** @return list<ComponentLibraryDiagnostic> */
    public function diagnostics(): array;
}
