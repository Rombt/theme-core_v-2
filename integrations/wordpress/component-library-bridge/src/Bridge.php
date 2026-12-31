<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibraryBridge;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Throwable;

/**
 * Publishes the Catalog from an already initialized Core Composition Runtime.
 *
 * The WordPress host that owns the runtime must dispatch the
 * theme_core/composition_runtime_ready action with that runtime.
 */
final class Bridge
{
    public const RUNTIME_READY_ACTION = 'theme_core/composition_runtime_ready';
    public const CATALOG_FILTER = 'theme_core/component_library_catalog';

    public function registerRuntime(mixed $runtime): bool
    {
        if (
            !interface_exists(CompositionRuntimeInterface::class)
            || !interface_exists(ComponentLibraryCatalog::class)
            || !$runtime instanceof CompositionRuntimeInterface
            || !function_exists('add_filter')
        ) {
            return false;
        }

        try {
            $catalog = $runtime->services()->get(ComponentLibraryCatalog::class);
        } catch (Throwable) {
            return false;
        }

        if (!$catalog instanceof ComponentLibraryCatalog) {
            return false;
        }

        add_filter(
            self::CATALOG_FILTER,
            static function (mixed $currentCatalog) use ($catalog): mixed {
                return $currentCatalog instanceof ComponentLibraryCatalog
                    ? $currentCatalog
                    : $catalog;
            },
            10,
            1,
        );

        return true;
    }
}
