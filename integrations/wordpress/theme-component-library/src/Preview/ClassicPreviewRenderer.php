<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewContext;
use RuntimeException;
use Throwable;

final readonly class ClassicPreviewRenderer
{
    public function render(string $entrypoint, ComponentLibraryPreviewContext $context): string
    {
        $previewData = new PreviewDataGuard();
        PreviewDataGuard::activate($previewData);
        ob_start();

        try {
            (static function (string $__file, ComponentLibraryPreviewContext $context, PreviewDataGuard $previewData): void {
                $block = $context->block;
                $packageRoot = $context->packageRoot;
                $libraryRoot = $context->libraryRoot;
                require $__file;
            })($entrypoint, $context, $previewData);

            $content = (string) ob_get_contents();
            $notice = $previewData->notice();

            if ($notice !== '') {
                return $notice;
            }

            // Standalone library Blocks have no Theme IR child tree.
            return preg_replace_callback(
                '/@slot_(\\d+)(?!\\d)/',
                static fn (array $matches): string => sprintf(
                    '<div class="tcl-preview-slot-unavailable" role="status">%s</div>',
                    esc_html(sprintf(
                        'Preview content unavailable: slot %s has no assigned child Block.',
                        $matches[1],
                    )),
                ),
                $content,
            ) ?? $content;
        } catch (Throwable $exception) {
            throw new RuntimeException('Classic Preview rendering failed.', 0, $exception);
        } finally {
            ob_end_clean();
            PreviewDataGuard::deactivate();
        }
    }
}
