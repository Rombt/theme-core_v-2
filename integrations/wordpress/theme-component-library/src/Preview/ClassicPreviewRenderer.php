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
        ob_start();
        try {
            (static function (string $__file, ComponentLibraryPreviewContext $context): void {
                $block = $context->block;
                $packageRoot = $context->packageRoot;
                $libraryRoot = $context->libraryRoot;
                $previewData = new PreviewDataGuard();
                require $__file;
            })($entrypoint, $context);

            return (string) ob_get_contents();
        } catch (Throwable $exception) {
            throw new RuntimeException('Classic Preview rendering failed.', 0, $exception);
        } finally {
            ob_end_clean();
        }
    }
}
