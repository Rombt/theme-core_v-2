<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Process;

use RuntimeException;
use Rombt\ThemeCore\Runtime\Contracts\ExternalProcessRunnerInterface;
use Symfony\Component\Process\Process;

final class ExternalProcessRunner implements ExternalProcessRunnerInterface
{
    /**
     * @param list<string> $command
     * @param list<int> $successfulExitCodes
     */
    public function run(array $command, array $successfulExitCodes = [0]): void
    {
        $process = new Process($command);
        $process->setTimeout(null);
        $process->run();

        if (in_array($process->getExitCode(), $successfulExitCodes, true)) {
            return;
        }

        throw new RuntimeException(
            sprintf(
                "External process failed with exit code %s.\nSTDOUT:\n%s\nSTDERR:\n%s",
                $process->getExitCode(),
                trim($process->getOutput()),
                trim($process->getErrorOutput()),
            ),
        );
    }
}
