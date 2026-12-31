<?php

declare(strict_types=1);

namespace Rombt\\ThemeComponentLibrary\\Api;

use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreview;

final class CorePreviewProvider
{
    public const PREVIEW_FILTER = 'theme_core/component_library_preview';

    public function preview(): ?ComponentLibraryPreview
    {
        if (!interface_exists(ComponentLibraryPreview::class) || !function_exists('apply_filters')) {
            return null;
        }

        $preview = apply_filters(self::PREVIEW_FILTER, null);

        return $preview instanceof ComponentLibraryPreview ? $preview : null;
    }
}
