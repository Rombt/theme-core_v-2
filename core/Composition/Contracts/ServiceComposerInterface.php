<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Composition\Contracts;

interface ServiceComposerInterface
{
    public function get(string $identifier): object;

    public function registerInstance(string $identifier, object $instance): void;
}
