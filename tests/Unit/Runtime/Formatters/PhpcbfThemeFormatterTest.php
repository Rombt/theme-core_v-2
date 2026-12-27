<?php

declare(strict_types=1);

namespace Tests\Unit\Runtime\Formatters;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Application\ProjectRoot;
use Rombt\ThemeCore\Runtime\Contracts\ExternalProcessRunnerInterface;
use Rombt\ThemeCore\Runtime\Formatters\PhpcbfThemeFormatter;

final class PhpcbfThemeFormatterTest extends TestCase
{
    public function testAllowsThePhpCodeSnifferThreeAutoFixExitCode(): void
    {
        $projectRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'theme-core';
        $themePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'generated-theme';

        $processRunner = $this->createMock(ExternalProcessRunnerInterface::class);
        $processRunner
            ->expects(self::once())
            ->method('run')
            ->with(
                [
                    $projectRoot
                        . DIRECTORY_SEPARATOR . 'vendor'
                        . DIRECTORY_SEPARATOR . 'bin'
                        . DIRECTORY_SEPARATOR . 'phpcbf.bat',
                    '--standard=' . $projectRoot
                        . DIRECTORY_SEPARATOR . 'core'
                        . DIRECTORY_SEPARATOR . 'Runtime'
                        . DIRECTORY_SEPARATOR . 'Formatters'
                        . DIRECTORY_SEPARATOR . 'conf'
                        . DIRECTORY_SEPARATOR . '.phpcs.xml',
                    $themePath,
                ],
                [0, 1],
            );

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::PROJECT_ROOT => new ProjectRoot($projectRoot),
        ]));

        (new PhpcbfThemeFormatter($processRunner, $application))->format([$themePath]);
    }
}
