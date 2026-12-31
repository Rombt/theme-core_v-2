<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Composition\Assembler;

use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Bootstrap\Kernel;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;

final readonly class CompositionRuntimeContext
{
    public function __construct(
        public Application $application,
        public Kernel $kernel,
        public CompositionRuntimeInterface $runtime,
    ) {
    }
}
