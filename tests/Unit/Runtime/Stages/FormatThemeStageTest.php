<?php

declare(strict_types=1);

namespace Tests\Unit\Runtime\Stages;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\Contracts\Logging\LoggerInterface;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\ThemeFormatterInterface;
use Rombt\ThemeCore\Runtime\Session\BuildSession;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\Runtime\Stages\FormatThemeStage;

final class FormatThemeStageTest extends TestCase
{
    public function testLogsStartAndSuccessfulCompletionForEachFormatter(): void
    {
        $themePaths = ['/tmp/generated-theme'];
        $entries = [];

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects(self::exactly(4))
            ->method('write')
            ->willReturnCallback(
                static function (DiagnosticEntry $entry) use (&$entries): void {
                    $entries[] = $entry;
                },
            );

        $firstFormatter = $this->createMock(ThemeFormatterInterface::class);
        $firstFormatter->expects(self::once())->method('format')->with($themePaths);

        $secondFormatter = $this->createMock(ThemeFormatterInterface::class);
        $secondFormatter->expects(self::once())->method('format')->with($themePaths);

        $result = (new FormatThemeStage([
            $firstFormatter,
            $secondFormatter,
        ]))->execute(
            $this->executionContext($themePaths),
            $this->application($logger),
        );

        self::assertTrue($result->isSuccess());
        self::assertSame([
            sprintf('Theme formatter started: %s', $firstFormatter::class),
            sprintf('Theme formatter completed successfully: %s', $firstFormatter::class),
            sprintf('Theme formatter started: %s', $secondFormatter::class),
            sprintf('Theme formatter completed successfully: %s', $secondFormatter::class),
        ], array_map(
            static fn (DiagnosticEntry $entry): string => $entry->message(),
            $entries,
        ));
        self::assertSame(
            [DiagnosticLevel::INFO, DiagnosticLevel::INFO, DiagnosticLevel::INFO, DiagnosticLevel::INFO],
            array_map(
                static fn (DiagnosticEntry $entry): DiagnosticLevel => $entry->level(),
                $entries,
            ),
        );
        self::assertSame('format_theme', $entries[0]->context()->get('stage'));
        self::assertSame($firstFormatter::class, $entries[0]->metadata()['formatter']);
    }

    public function testLogsFormatterFailureWithoutLoggingSuccessfulCompletion(): void
    {
        $themePaths = ['/tmp/generated-theme'];
        $entries = [];
        $failure = new RuntimeException('Formatter process failed.');

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects(self::exactly(2))
            ->method('write')
            ->willReturnCallback(
                static function (DiagnosticEntry $entry) use (&$entries): void {
                    $entries[] = $entry;
                },
            );

        $formatter = $this->createMock(ThemeFormatterInterface::class);
        $formatter
            ->expects(self::once())
            ->method('format')
            ->with($themePaths)
            ->willThrowException($failure);

        $result = (new FormatThemeStage([$formatter]))->execute(
            $this->executionContext($themePaths),
            $this->application($logger),
        );

        self::assertFalse($result->isSuccess());
        self::assertSame($failure, $result->getError());
        self::assertSame(
            [
                sprintf('Theme formatter started: %s', $formatter::class),
                sprintf('Theme formatter failed: %s. %s', $formatter::class, $failure->getMessage()),
            ],
            array_map(
                static fn (DiagnosticEntry $entry): string => $entry->message(),
                $entries,
            ),
        );
        self::assertSame(DiagnosticLevel::ERROR, $entries[1]->level());
        self::assertSame($formatter::class, $entries[1]->metadata()['formatter']);
        self::assertSame($failure->getMessage(), $entries[1]->metadata()['error']);
    }

    /**
     * @param list<string> $themePaths
     */
    private function executionContext(array $themePaths): ExecutionContext
    {
        $session = $this->createMock(BuildSession::class);
        $session
            ->method('getResource')
            ->with(SessionKeys::THEME_BUILD_PATHS)
            ->willReturn($themePaths);

        return new ExecutionContext(
            $session,
            $this->createStub(CompositionRuntimeInterface::class),
        );
    }

    private function application(LoggerInterface $logger): Application
    {
        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::LOGGER => $logger,
        ]));

        return $application;
    }
}
