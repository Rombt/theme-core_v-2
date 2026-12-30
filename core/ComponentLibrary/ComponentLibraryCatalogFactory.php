<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;

final readonly class ComponentLibraryCatalogFactory
{
    /** @param iterable<ThemeConfigurationPackage> $packages */
    public function create(iterable $packages): ComponentLibraryCatalog
    {
        $registrations = [];
        $diagnostics = [];
        foreach ($packages as $package) {
            foreach ($package->componentLibraries()->all() as $registration) {
                $registrations[] = $registration;
            }
            array_push($diagnostics, ...$package->componentLibraryDiagnostics());
        }

        $counts = [];
        foreach ($registrations as $registration) {
            $identity = $registration->identity();
            $counts[$identity] = ($counts[$identity] ?? 0) + 1;
        }
        $conflicts = [];
        foreach ($registrations as $registration) {
            if (($counts[$registration->identity()] ?? 0) > 1) {
                $conflicts[$registration->identity()] = true;
            }
        }
        foreach (array_keys($conflicts) as $identity) {
            $diagnostics[] = new ComponentLibraryDiagnostic(
                code: 'component_library_identity_conflict',
                message: sprintf('Conflicting Component Library identity "%s"; all conflicting registrations were rejected.', $identity),
                packageId: explode('/', $identity, 2)[0],
                libraryId: explode('/', $identity, 2)[1] ?? null,
            );
        }
        $registrations = array_values(array_filter(
            $registrations,
            static fn (ComponentLibraryRegistration $registration): bool => !isset($conflicts[$registration->identity()]),
        ));

        return new ComponentLibraryRegistry($registrations, $diagnostics);
    }
}
