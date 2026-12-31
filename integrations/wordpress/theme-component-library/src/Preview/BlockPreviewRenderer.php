<?php

declare(strict_types=1);

namespace Rombt\\ThemeComponentLibrary\\Preview;

use RuntimeException;

final readonly class BlockPreviewRenderer
{
    public function render(string $entrypoint): string
    {
        $markup = file_get_contents($entrypoint);
        if (!is_string($markup)) {
            throw new RuntimeException('Block Markup could not be read.');
        }

        return function_exists('do_blocks') ? do_blocks($markup) : $markup;
    }
}
