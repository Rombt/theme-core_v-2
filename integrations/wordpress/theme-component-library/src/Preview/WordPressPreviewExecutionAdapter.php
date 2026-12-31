<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewContext;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewExecutionAdapter;
use RuntimeException;
use Throwable;

final class WordPressPreviewExecutionAdapter implements ComponentLibraryPreviewExecutionAdapter
{
    public function render(ComponentLibraryPreviewContext $context): string
    {
        $entrypoint = $this->entrypoint($context);
        if ($entrypoint === null) {
            throw new RuntimeException('No supported PHP or Block Markup entrypoint exists for this Block.');
        }

        try {
            $extension = strtolower(pathinfo($entrypoint, PATHINFO_EXTENSION));
            if ($extension === 'php') {
                ob_start();
                try {
                    (static function (string $__file, ComponentLibraryPreviewContext $context): void {
                        $block = $context->block;
                        $packageRoot = $context->packageRoot;
                        $libraryRoot = $context->libraryRoot;
                        require $__file;
                    })($entrypoint, $context);
                    $content = (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
            } elseif (in_array($extension, ['html', 'htm'], true)) {
                $markup = file_get_contents($entrypoint);
                if (!is_string($markup)) {
                    throw new RuntimeException('Block Markup could not be read.');
                }
                $content = function_exists('do_blocks') ? do_blocks($markup) : $markup;
            } else {
                throw new RuntimeException('Unsupported Preview entrypoint type.');
            }

            return $this->document($content);
        } catch (Throwable $exception) {
            error_log('Theme Component Library Preview execution failed: ' . $exception->getMessage());
            throw new RuntimeException('The Block Preview could not be executed.', 0, $exception);
        }
    }

    private function entrypoint(ComponentLibraryPreviewContext $context): ?string
    {
        $candidates = $context->implementationPath !== null ? [$context->implementationPath, ...$context->resourcePaths] : $context->resourcePaths;
        foreach ([
            'preview.php',
            'index.php',
            'block.php',
            'markup.html',
            'index.html',
            'block.html',
        ] as $name) {
            $candidates[] = $context->blockRoot . DIRECTORY_SEPARATOR . $name;
        }

        foreach ($candidates as $candidate) {
            if (!is_file($candidate)) {
                continue;
            }
            $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
            if (in_array($extension, ['php', 'html', 'htm'], true)) {
                return $candidate;
            }
        }

        return null;
    }

    private function document(string $content): string
    {
        $nonce = function_exists('wp_create_nonce') ? wp_create_nonce('tcl-preview-message') : '';
        $nonceJson = json_encode($nonce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return '<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '</head><body style="margin:0">'
            . $content
            . '<script>(function(){const send=function(){parent.postMessage({type:"tcl-preview-height",height:Math.max(document.documentElement.scrollHeight,document.body.scrollHeight),nonce:'
            . $nonceJson
            . '},"*");};new ResizeObserver(send).observe(document.documentElement);window.addEventListener("load",send);send();})();</script>'
            . '</body></html>';
    }
}
