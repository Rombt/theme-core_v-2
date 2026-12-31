<?php

declare(strict_types=1);

namespace Rombt\ThemeCoreRuntimeHost;

use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use RuntimeException;

final class RuntimePublisher
{
    public const RUNTIME_READY_ACTION = 'theme_core/composition_runtime_ready';

    public function publish(CompositionRuntimeInterface $runtime): void
    {
        if (!function_exists('do_action')) {
            throw new RuntimeException('WordPress action API is unavailable.');
        }

        do_action(self::RUNTIME_READY_ACTION, $runtime);
    }
}
