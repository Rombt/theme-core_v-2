<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackageLoaderFactory;
use Throwable;

final readonly class ComponentLibraryCatalogRuntimeRegistrar
{
    public function register(CompositionRuntimeInterface $runtime): ComponentLibraryCatalog
    {
        $packageLoader = (new ThemeConfigurationPackageLoaderFactory())->create();
        $packages = [];
        $loadDiagnostics = [];

        foreach ($runtime->packageRegistry()->all() as $registration) {
            try {
                $packages[] = $packageLoader->load($registration);
            } catch (Throwable $exception) {
                $loadDiagnostics[] = new ComponentLibraryDiagnostic(
                    code: 'component_library_package_load_failed',
                    message: sprintf(
                        'Package could not be loaded for Component Library discovery: %s',
                        $exception->getMessage(),
                    ),
                    packageId: $registration->id()->value(),
                );
            }
        }

        $catalog = (new ComponentLibraryCatalogFactory())->create($packages);
        if ($loadDiagnostics !== []) {
            $catalog = new ComponentLibraryRegistry(
                $catalog->all(),
                [...$catalog->diagnostics(), ...$loadDiagnostics],
            );
        }

        $runtime->services()->registerInstance(ComponentLibraryCatalog::class, $catalog);
        $runtime->services()->registerInstance(
            ComponentLibraryPreview::class,
            new ComponentLibraryPreviewService($catalog, $runtime->packageRegistry(), $runtime->services()),
        );

        return $catalog;
    }
}
