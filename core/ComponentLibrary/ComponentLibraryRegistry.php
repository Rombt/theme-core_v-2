<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class ComponentLibraryRegistry implements ComponentLibraryCatalog
{
    /** @var array<string, ComponentLibraryRegistration> */
    private array $registrations;

    /** @var list<ComponentLibraryDiagnostic> */
    private array $diagnostics;

    /**
     * @param iterable<ComponentLibraryRegistration> $registrations
     * @param iterable<ComponentLibraryDiagnostic> $diagnostics
     */
    public function __construct(iterable $registrations = [], iterable $diagnostics = [])
    {
        $indexed = [];
        foreach ($registrations as $registration) {
            $key = $registration->identity();
            if (isset($indexed[$key])) {
                throw new InvalidArgumentException(sprintf('Duplicate Component Library identity "%s".', $key));
            }
            $indexed[$key] = $registration;
        }
        $this->registrations = $indexed;
        $this->diagnostics = is_array($diagnostics) ? array_values($diagnostics) : iterator_to_array($diagnostics, false);
    }

    /** @return list<ComponentLibraryRegistration> */
    public function all(): array { return array_values($this->registrations); }

    public function find(string $packageId, string $libraryId): ?ComponentLibraryRegistration
    {
        return $this->registrations[$packageId . '/' . $libraryId] ?? null;
    }

    /** @return list<ComponentLibraryDiagnostic> */
    public function diagnostics(): array { return $this->diagnostics; }
}
