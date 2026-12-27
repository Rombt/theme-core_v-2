<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Contracts;

interface ExternalProcessRunnerInterface
{
    /**
     * @param list<string> $command
     * @param list<int> $successfulExitCodes
     */
    public function run(array $command, array $successfulExitCodes = [0]): void;
}
