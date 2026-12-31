<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewContext;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewExecutionAdapter;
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
        $this->enqueueResources($context);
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
                    $resolvedNested = realpath($nested);
                    if (
                        $resolvedNested !== false
                        && is_file($resolvedNested)
                        && $this->isWithin($resolvedNested, $context->libraryRoot)
                    ) {
                        return $resolvedNested;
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
            $resolvedCandidate = realpath($candidate);
            if (
                $resolvedCandidate !== false
                && is_file($resolvedCandidate)
                && $this->isWithin($resolvedCandidate, $context->libraryRoot)
            ) {
                return $resolvedCandidate;
            }
        }

        return null;
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }

    private function enqueueResources(ComponentLibraryPreviewContext $context): void
    {
        if (!function_exists('wp_enqueue_style') || !function_exists('wp_enqueue_script')) {
            return;
        }

        foreach ($context->block->resources as $index => $reference) {
            $path = $context->resourcePaths[$index] ?? null;
            if (!is_string($path)) {
                continue;
            }

            if (is_file($path)) {
                $this->enqueueResourceFile($context, $reference->value, $path, (string) $index);
                continue;
            }

            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || $file->isLink() || !$file->isFile()) {
                    continue;
                }

                $resolved = realpath($file->getPathname());
                if ($resolved === false || !$this->isWithin($resolved, $context->libraryRoot)) {
                    continue;
                }

                $relative = ltrim(
                    substr($resolved, strlen(rtrim($context->libraryRoot, '/\\'))),
                    '/\\',
                );
                $resourceReference = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
                $this->enqueueResourceFile($context, $resourceReference, $resolved, $index . '-' . md5($resourceReference));
            }
        }
    }

    private function enqueueResourceFile(
        ComponentLibraryPreviewContext $context,
        string $resourceReference,
        string $path,
        string $index,
    ): void {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($extension, ['css', 'js'], true)) {
            return;
        }

        $url = add_query_arg(
            [
                'resource' => $resourceReference,
                '_wpnonce' => wp_create_nonce('wp_rest'),
            ],
            rest_url(
                PreviewController::REST_NAMESPACE
                . '/resource/' . rawurlencode($context->library->packageId->value())
                . '/' . rawurlencode($context->library->descriptor->id->value)
                . '/' . rawurlencode($context->block->id->value)
            ),
        );
        $handle = 'tcl-preview-' . substr(hash('sha256', $context->library->identity() . '/' . $context->block->id->value . '/' . $index), 0, 16);

        if ($extension === 'css') {
            wp_register_style($handle, $url, [], null);
            wp_enqueue_style($handle);
        } else {
            wp_register_script($handle, $url, [], null, true);
            wp_enqueue_script($handle);
        }
    }

    private function document(string $content): string
    {
        ob_start();
        if (function_exists('wp_print_styles')) {
            wp_print_styles();
        }
        if (function_exists('wp_print_head_scripts')) {
            wp_print_head_scripts();
        }
        $headAssets = (string) ob_get_clean();

        ob_start();
        if (function_exists('wp_print_footer_scripts')) {
            wp_print_footer_scripts();
        }
        $footerAssets = (string) ob_get_clean();

        return '<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . $headAssets
            . '</head><body style="margin:0">'
            . $content
            . $footerAssets
            . '<script>(function(){const send=function(){parent.postMessage({type:"tcl-preview-height",height:Math.max(document.documentElement.scrollHeight,document.body.scrollHeight)},"*");};new ResizeObserver(send).observe(document.documentElement);window.addEventListener("load",send);send();})();</script>'
            . '</body></html>';
    }
}
