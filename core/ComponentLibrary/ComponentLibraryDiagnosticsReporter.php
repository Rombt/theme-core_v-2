<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;

final readonly class ComponentLibraryDiagnosticsReporter
{
    /**
     * @param iterable<ComponentLibraryDiagnostic> $componentDiagnostics
     */
    public function report(DiagnosticsService $diagnostics, iterable $componentDiagnostics): void
    {
        foreach ($componentDiagnostics as $diagnostic) {
            $diagnostics->create(
                DiagnosticLevel::WARNING,
                $diagnostic->message,
                new DiagnosticContext([
                    'stage' => 'component_library_catalog',
                    'package_id' => $diagnostic->packageId,
                    'library_id' => $diagnostic->libraryId,
                ]),
                [
                    'code' => $diagnostic->code,
                    'package_id' => $diagnostic->packageId,
                    'library_id' => $diagnostic->libraryId,
                ],
            );
        }
    }
}
