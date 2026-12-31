<?php

declare(strict_types=1);

namespace Rombt\\ThemeComponentLibrary\\Preview;

use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewContext;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewExecutionAdapter;
use RuntimeException;

final readonly class WordPressPreviewExecutionAdapter implements ComponentLibraryPreviewExecutionAdapter
{
    public function __construct(
        private ClassicPreviewRenderer $classic = new ClassicPreviewRenderer(),
        private BlockPreviewRenderer $block = new BlockPreviewRenderer(),
    ) {
    }

    public function render(ComponentLibraryPreviewContext $context): string
    {
        $entrypoint = $this->entrypoint($context);
        if ($entrypoint === null) {
            throw new RuntimeException('No supported PHP or Block Markup entrypoint exists for this Block.');
        }

        $extension = strtolower(pathinfo($entrypoint, PATHINFO_EXTENSION));
        $content = match ($extension) {
            'php' => $this->classic->render($entrypoint, $context),
            'html', 'htm' => $this->block->render($entrypoint),
            default => throw new RuntimeException('Unsupported Preview entrypoint type.'),
        };

        return $this->document($content);
    }

    private function entrypoint(ComponentLibraryPreviewContext $context): ?string
    {
        $candidates = $context->implementationPath !== null
            ? [$context->implementationPath, ...$context->resourcePaths]
            : $context->resourcePaths;

        $names = ['preview.php', 'index.php', 'block.php', 'markup.html', 'index.html', 'block.html'];
        foreach ($candidates as $candidate) {
            if (is_dir($candidate)) {
                foreach ($names as $name) {
                    $nested = $candidate . DIRECTORY_SEPARATOR . $name;
                    if (is_file($nested)) {
                        $candidates[] = $nested;
                    }
                }
                continue;
            }

            if (!is_file($candidate)) {
                continue;
            }

            $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
            if (in_array($extension, ['php', 'html', 'htm'], true)) {
                return $candidate;
            }
        }

        foreach ($names as $name) {
            $candidate = $context->blockRoot . DIRECTORY_SEPARATOR . $name;
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function document(string $content): string
    {
        return '<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '</head><body style="margin:0">'
            . $content
            . '<script>(function(){const send=function(){parent.postMessage({type:"tcl-preview-height",height:Math.max(document.documentElement.scrollHeight,document.body.scrollHeight)},"*");};new ResizeObserver(send).observe(document.documentElement);window.addEventListener("load",send);send();})();</script>'
            . '</body></html>';
    }
}
