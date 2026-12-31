<?php

declare(strict_types=1);

namespace Rombt\\ThemeComponentLibrary\\Preview;

use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewContext;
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

            return $notice !== '' ? $notice : $content;
        } catch (Throwable $exception) {
            throw new RuntimeException('Classic Preview rendering failed.', 0, $exception);
        } finally {
            ob_end_clean();
            PreviewDataGuard::deactivate();
        }
    }
}
