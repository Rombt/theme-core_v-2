<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Api;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog;

final class CoreCatalogProvider
{
    public const CATALOG_FILTER = 'theme_core/component_library_catalog';

    public function isCompatibleApiLoaded(): bool
    {
        return interface_exists(ComponentLibraryCatalog::class);
    }

    public function catalog(): ?ComponentLibraryCatalog
    {
        if (!$this->isCompatibleApiLoaded() || !function_exists('apply_filters')) {
            return null;
        }

        $catalog = apply_filters(self::CATALOG_FILTER, null);

        return $catalog instanceof ComponentLibraryCatalog ? $catalog : null;
    }
}
