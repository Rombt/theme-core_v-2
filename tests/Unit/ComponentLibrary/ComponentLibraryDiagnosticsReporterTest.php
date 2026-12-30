<?php

declare(strict_types=1);

namespace Tests\Unit\ComponentLibrary;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDiagnostic;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDiagnosticsReporter;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;

final class ComponentLibraryDiagnosticsReporterTest extends TestCase
{
    public function testReportsEachLibraryDiagnosticWithCompleteContextAndMetadata(): void
    {
        $service = new DiagnosticsService(new DiagnosticCollector(), new DiagnosticReportBuilder());

        (new ComponentLibraryDiagnosticsReporter())->report($service, [
            new ComponentLibraryDiagnostic(
                code: 'component_library_registration_failed',
                message: 'Invalid descriptor.',
                packageId: 'theme-package',
                libraryId: 'marketing',
            ),
            new ComponentLibraryDiagnostic(
                code: 'component_library_registration_failed',
                message: 'Invalid declaration.',
                packageId: 'theme-package',
            ),
        ]);

        $entries = $service->report()->entries();
        self::assertCount(2, $entries);

        self::assertSame(DiagnosticLevel::WARNING, $entries[0]->level());
        self::assertSame('Invalid descriptor.', $entries[0]->message());
        self::assertSame('component_library_registration_failed', $entries[0]->metadata()['code']);
        self::assertSame('theme-package', $entries[0]->context()->get('package_id'));
        self::assertSame('marketing', $entries[0]->context()->get('library_id'));
        self::assertSame('theme-package', $entries[0]->metadata()['package_id']);
        self::assertSame('marketing', $entries[0]->metadata()['library_id']);

        self::assertSame('theme-package', $entries[1]->context()->get('package_id'));
        self::assertNull($entries[1]->context()->get('library_id'));
        self::assertNull($entries[1]->metadata()['library_id']);
    }

    public function testEmptyDiagnosticsDoNotCreateEntries(): void
    {
        $service = new DiagnosticsService(new DiagnosticCollector(), new DiagnosticReportBuilder());

        (new ComponentLibraryDiagnosticsReporter())->report($service, []);

        self::assertSame([], $service->report()->entries());
    }
}
