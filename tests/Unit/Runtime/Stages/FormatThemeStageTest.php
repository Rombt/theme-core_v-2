<?php

declare(strict_types=1);

namespace Tests\Unit\Runtime\Stages;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\ArtifactCollection;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\ThemeFormatterInterface;
use Rombt\ThemeCore\Runtime\Session\BuildResources;
use Rombt\ThemeCore\Runtime\Session\BuildSession;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\Runtime\Stages\FormatThemeStage;
use Rombt\ThemeCore\ThemeConfiguration\DiscoveredPackage;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;

final class FormatThemeStageTest extends TestCase
{
    public function testRecordsStartAndSuccessfulCompletionForEachFormatter(): void
    {
        $themePaths = ['/tmp/generated-theme'];
        $diagnostics = $this->diagnostics();

        $firstFormatter = $this->createMock(ThemeFormatterInterface::class);
        $firstFormatter->expects(self::once())->method('format')->with($themePaths);

        $secondFormatter = $this->createMock(ThemeFormatterInterface::class);
        $secondFormatter->expects(self::once())->method('format')->with($themePaths);

        $result = (new FormatThemeStage([
            $firstFormatter,
            $secondFormatter,
        ]))->execute(
            $this->executionContext($themePaths),
            $this->application($diagnostics),
        );

        $entries = $diagnostics->report()->entries();

        self::assertTrue($result->isSuccess());
        self::assertSame([
            sprintf('Theme formatter started: %s', $firstFormatter::class),
            sprintf('Theme formatter completed successfully: %s', $firstFormatter::class),
            sprintf('Theme formatter started: %s', $secondFormatter::class),
            sprintf('Theme formatter completed successfully: %s', $secondFormatter::class),
        ], array_map(
            static fn ($entry): string => $entry->message(),
            $entries,
        ));
        self::assertSame(
            [DiagnosticLevel::INFO, DiagnosticLevel::INFO, DiagnosticLevel::INFO, DiagnosticLevel::INFO],
            array_map(
                static fn ($entry): DiagnosticLevel => $entry->level(),
                $entries,
            ),
        );
        self::assertSame('format_theme', $entries[0]->context()->get('stage'));
        self::assertSame($firstFormatter::class, $entries[0]->metadata()['formatter']);
        self::assertSame($themePaths, $entries[0]->metadata()['theme_paths']);
    }

    public function testRecordsFormatterFailureWithoutRecordingSuccessfulCompletion(): void
    {
        $themePaths = ['/tmp/generated-theme'];
        $diagnostics = $this->diagnostics();
        $failure = new RuntimeException('Formatter process failed.');

        $formatter = $this->createMock(ThemeFormatterInterface::class);
        $formatter
            ->expects(self::once())
            ->method('format')
            ->with($themePaths)
            ->willThrowException($failure);

        $result = (new FormatThemeStage([$formatter]))->execute(
            $this->executionContext($themePaths),
            $this->application($diagnostics),
        );

        $entries = $diagnostics->report()->entries();

        self::assertFalse($result->isSuccess());
        self::assertSame($failure, $result->getError());
        self::assertSame(
            [
                sprintf('Theme formatter started: %s', $formatter::class),
                sprintf('Theme formatter failed: %s. %s', $formatter::class, $failure->getMessage()),
            ],
            array_map(
                static fn ($entry): string => $entry->message(),
                $entries,
            ),
        );
        self::assertSame(DiagnosticLevel::ERROR, $entries[1]->level());
        self::assertSame($formatter::class, $entries[1]->metadata()['formatter']);
        self::assertSame($failure->getMessage(), $entries[1]->metadata()['error']);
    }

    private function diagnostics(): DiagnosticsService
    {
        return new DiagnosticsService(
            new DiagnosticCollector(),
            new DiagnosticReportBuilder(),
        );
    }

    /**
     * @param list<string> $themePaths
     */
    private function executionContext(array $themePaths): ExecutionContext
    {
        $package = new ThemeConfigurationPackage(
            new DiscoveredPackage(
                new PackageId('test-theme'),
                [
                    'name' => 'Test Theme',
                    'build' => ['architectures' => ['classic']],
                ],
                '/packages/test-theme',
            ),
            new DomainCollection(),
        );

        $session = new BuildSession(
            'test-session',
            $package,
            new BuildResources(),
            new ArtifactCollection(),
        );
        $session->setResource(SessionKeys::THEME_BUILD_PATHS, $themePaths);

        return new ExecutionContext(
            $session,
            $this->createStub(CompositionRuntimeInterface::class),
        );
    }

    private function application(DiagnosticsService $diagnostics): Application
    {
        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::DIAGNOSTICS => $diagnostics,
        ]));

        return $application;
    }
}
