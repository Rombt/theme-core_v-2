<?php

declare(strict_types=1);

namespace Rombt\ThemeCoreRuntimeHost;

use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalogRuntimeRegistrar;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDiagnosticsReporter;
use Rombt\ThemeCore\Composition\Assembler\CompositionRuntimeFactory;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use RuntimeException;

final class RuntimeHost
{
    private bool $booted = false;

    public function __construct(private readonly string $themeCoreRoot)
    {
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $root = realpath($this->themeCoreRoot);
        if ($root === false || !is_file($root . '/vendor/autoload.php')) {
            throw new RuntimeException('THEME_CORE_ROOT must point to an installed Theme Core v2 repository.');
        }

        require_once $root . '/vendor/autoload.php';

        $context = (new CompositionRuntimeFactory())->create($root);
        $catalog = (new ComponentLibraryCatalogRuntimeRegistrar())->register($context->runtime);

        $diagnostics = $context->application->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
        if ($diagnostics instanceof DiagnosticsService) {
            (new ComponentLibraryDiagnosticsReporter())->report($diagnostics, $catalog->diagnostics());
        }

        (new RuntimePublisher())->publish($context->runtime);
        $this->booted = true;
    }
}
