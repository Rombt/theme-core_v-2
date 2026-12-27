<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Stages;

use RuntimeException;
use Throwable;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Contracts\ThemeFormatterInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;

final readonly class FormatThemeStage implements StageInterface
{
    /**
     * @param list<ThemeFormatterInterface> $formatters
     */
    public function __construct(
        private array $formatters,
    ) {
    }

    public function execute(
        ExecutionContext $context,
        Application $app,
    ): StageResult {
        $formatterName = null;
        $diagnostics = null;

        try {
            $diagnostics = $app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);

            if (!$diagnostics instanceof DiagnosticsService) {
                throw new RuntimeException('Application diagnostics service is not available.');
            }

            $themePaths = $context
                ->session()
                ->getResource(SessionKeys::THEME_BUILD_PATHS);

            if (!is_array($themePaths)) {
                throw new RuntimeException(
                    'Theme build paths are not available.',
                );
            }

            /** @var list<string> $themePaths */
            foreach ($this->formatters as $formatter) {
                $formatterName = $formatter::class;

                $this->writeDiagnostic(
                    $diagnostics,
                    DiagnosticLevel::INFO,
                    sprintf('Theme formatter started: %s', $formatterName),
                    $formatterName,
                    $themePaths,
                );

                $formatter->format($themePaths);

                $this->writeDiagnostic(
                    $diagnostics,
                    DiagnosticLevel::INFO,
                    sprintf('Theme formatter completed successfully: %s', $formatterName),
                    $formatterName,
                    $themePaths,
                );

                $formatterName = null;
            }

            return new StageResult(
                success: true,
            );
        } catch (Throwable $e) {
            if ($formatterName !== null && $diagnostics instanceof DiagnosticsService) {
                $this->writeDiagnostic(
                    $diagnostics,
                    DiagnosticLevel::ERROR,
                    sprintf(
                        'Theme formatter failed: %s. %s',
                        $formatterName,
                        $e->getMessage(),
                    ),
                    $formatterName,
                    [],
                    $e,
                );
            }

            return new StageResult(
                success: false,
                error: $e,
            );
        }
    }

    /**
     * @param list<string> $themePaths
     */
    private function writeDiagnostic(
        DiagnosticsService $diagnostics,
        DiagnosticLevel $level,
        string $message,
        string $formatterName,
        array $themePaths,
        ?Throwable $exception = null,
    ): void {
        $metadata = [
            'formatter' => $formatterName,
            'theme_paths' => $themePaths,
        ];

        if ($exception !== null) {
            $metadata['exception'] = $exception::class;
            $metadata['error'] = $exception->getMessage();
        }

        $diagnostics->create(
            $level,
            $message,
            new DiagnosticContext([
                'stage' => 'format_theme',
                'formatter' => $formatterName,
            ]),
            $metadata,
        );
    }
}
