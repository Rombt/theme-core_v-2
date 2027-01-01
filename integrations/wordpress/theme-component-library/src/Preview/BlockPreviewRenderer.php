<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

use RuntimeException;

final readonly class BlockPreviewRenderer
{
    public function render(string $entrypoint): string
    {
        $markup = file_get_contents($entrypoint);
        if (!is_string($markup)) {
            throw new RuntimeException('Block Markup could not be read.');
        }

        $previewData = new PreviewDataGuard();
        PreviewDataGuard::activate($previewData);
        try {
            $content = (new PreviewDynamicBlockReadOnlyGuard())->run(
                static fn (): string => function_exists('do_blocks') ? do_blocks($markup) : $markup,
            );
            $notice = $previewData->notice();

            return $notice !== '' ? $notice : $content;
        } finally {
            PreviewDataGuard::deactivate();
        }
    }
}
