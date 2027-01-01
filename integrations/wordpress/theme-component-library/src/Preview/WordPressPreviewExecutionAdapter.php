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
        private PreviewTemplateTreeRenderer $treeRenderer = new PreviewTemplateTreeRenderer(),
    ) {
    }

    public function render(ComponentLibraryPreviewContext $context): string
    {
        if (function_exists('wp_enqueue_global_styles')) {
            wp_enqueue_global_styles();
        }
        if (function_exists('wp_enqueue_stored_styles')) {
            wp_enqueue_stored_styles();
        }

        $this->enqueueThemeResources($context);
        $this->enqueueResources($context);

        if ($context->templateTree !== null) {
            $entrypoint = $context->implementationPath ?? $context->blockRoot;
            $content = $this->treeRenderer->render($context->templateTree, $context);
        } else {
            $entrypoint = $this->entrypoint($context);
            if ($entrypoint === null) {
                throw new RuntimeException('No supported PHP or Block Markup entrypoint exists for this Block.');
            }

            $extension = strtolower(pathinfo($entrypoint, PATHINFO_EXTENSION));
            $content = match ($extension) {
                'php' => (new PreviewReadOnlyGuard())->run(
                    fn (): string => $this->classic->render($entrypoint, $context),
                ),
                'html', 'htm' => $this->block->render($entrypoint),
                default => throw new RuntimeException('Unsupported Preview entrypoint type.'),
            };
        }

        $content = $this->rewriteMarkupUrls($content, $context, $entrypoint);

        return $this->document($content);
    }

    private function entrypoint(ComponentLibraryPreviewContext $context): ?string
    {
        $candidates = $context->implementationPath !== null
            ? [$context->implementationPath, ...$context->resourcePaths]
            : $context->resourcePaths;

        $names = $context->architecture === 'classic'
            ? ['preview.php', 'classic.php', 'index.php', 'block.php', 'markup.html', 'index.html', 'block.html']
            : ['preview.html', 'block.html', 'markup.html', 'index.html', 'preview.php', 'index.php'];
        foreach ($candidates as $candidate) {
            if (is_dir($candidate)) {
                // Library Resources may name the PHP/HTML entrypoint after the Block ID.
                $resourceName = basename(rtrim($candidate, '/\\'));
                $candidateNames = array_values(array_unique([
                    $resourceName . '.php',
                    $resourceName . '.html',
                    ...$names,
                ]));
                foreach ($candidateNames as $name) {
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
        // realpath() returns native Windows separators, while callers may pass
        // equivalent paths containing forward slashes. Compare canonical separators.
        $path = rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $path), '/');
        $root = rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $root), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . '/');
    }

    private function rewriteMarkupUrls(
        string $markup,
        ComponentLibraryPreviewContext $context,
        string $entrypoint,
    ): string {
        $baseDirectory = is_dir($entrypoint)
            ? $entrypoint
            : ($this->isWithin($entrypoint, $context->libraryRoot) ? dirname($entrypoint) : $context->blockRoot);

        $rewritten = preg_replace_callback(
            '~\b(src|href|poster)\s*=\s*(["\'])(.*?)\2~i',
            function (array $matches) use ($context, $baseDirectory): string {
                $value = trim(html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5));
                if (
                    $value === ''
                    || str_starts_with($value, '#')
                    || str_starts_with($value, '/')
                    || preg_match('~^(?:data:|https?:|mailto:|tel:|//)~i', $value) === 1
                ) {
                    return $matches[0];
                }

                $candidate = realpath($baseDirectory . DIRECTORY_SEPARATOR . rawurldecode($value));
                if ($candidate === false || !is_file($candidate) || !$this->isWithin($candidate, $context->libraryRoot)) {
                    return $matches[0];
                }

                $relative = ltrim(
                    substr($candidate, strlen(rtrim($context->libraryRoot, '/\\'))),
                    '/\\',
                );
                $reference = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
                if ($this->isDeclaredResource($reference, $context)) {
                    return $matches[1] . '=' . $matches[2]
                        . esc_url($this->resourceUrl($reference, $context))
                        . $matches[2];
                }

                foreach ($context->themeResourcePaths as $componentResourceId => $resourcePath) {
                    $resourceRoot = dirname($resourcePath);
                    $themeCandidate = realpath($resourceRoot . DIRECTORY_SEPARATOR . rawurldecode($value));
                    if (
                        $themeCandidate === false
                        || !is_file($themeCandidate)
                        || !$this->isWithin($themeCandidate, $resourceRoot)
                    ) {
                        continue;
                    }

                    $themeRelative = ltrim(
                        substr($themeCandidate, strlen(rtrim($resourceRoot, '/\\'))),
                        '/\\',
                    );
                    $themeReference = str_replace(DIRECTORY_SEPARATOR, '/', $themeRelative);

                    return $matches[1] . '=' . $matches[2]
                        . esc_url($this->themeResourceUrl($themeReference, $componentResourceId, $context))
                        . $matches[2];
                }

                return $matches[0];
            },
            $markup,
        );

        return is_string($rewritten) ? $rewritten : $markup;
    }

    private function isDeclaredResource(string $reference, ComponentLibraryPreviewContext $context): bool
    {
        foreach ($context->block->resources as $declared) {
            if ($reference === $declared->value) {
                return true;
            }
            if (str_starts_with($reference, $declared->value . '/')) {
                $declaredPath = realpath(
                    $context->libraryRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $declared->value),
                );
                if ($declaredPath !== false && is_dir($declaredPath)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function resourceUrl(string $reference, ComponentLibraryPreviewContext $context): string
    {
        return add_query_arg(
            [
                'resource' => $reference,
                '_wpnonce' => wp_create_nonce('wp_rest'),
            ],
            rest_url(
                PreviewController::REST_NAMESPACE
                . '/resource/' . rawurlencode($context->library->packageId->value())
                . '/' . rawurlencode($context->library->descriptor->id->value)
                . '/' . rawurlencode($context->block->id->value)
            ),
        );
    }

    private function enqueueThemeResources(ComponentLibraryPreviewContext $context): void
    {
        if (!function_exists('wp_enqueue_style') || !function_exists('wp_enqueue_script')) {
            return;
        }

        foreach ($context->themeResourcePaths as $componentResourceId => $resourcePath) {
            $root = dirname($resourcePath);
            if (!is_dir($root)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || $file->isLink() || !$file->isFile()) {
                    continue;
                }

                $resolved = realpath($file->getPathname());
                if ($resolved === false || !$this->isWithin($resolved, $root)) {
                    continue;
                }

                $relative = ltrim(
                    substr($resolved, strlen(rtrim($root, '/\\'))),
                    '/\\',
                );
                $resourceReference = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
                $extension = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
                if (!in_array($extension, ['css', 'js'], true)) {
                    continue;
                }

                $url = $this->themeResourceUrl($resourceReference, $componentResourceId, $context);
                $handle = 'tcl-theme-preview-' . substr(
                    hash('sha256', $context->library->identity() . '/' . $context->block->id->value . '/' . $componentResourceId . '/' . $resourceReference),
                    0,
                    16,
                );

                if ($extension === 'css') {
                    wp_register_style($handle, $url, [], null);
                    wp_enqueue_style($handle);
                } else {
                    wp_register_script($handle, $url, [], null, true);
                    wp_enqueue_script($handle);
                }
            }
        }
    }

    private function themeResourceUrl(
        string $resourceReference,
        string $componentResourceId,
        ComponentLibraryPreviewContext $context,
    ): string {
        return add_query_arg(
            [
                'component_resource' => $componentResourceId,
                'resource' => $resourceReference,
                '_wpnonce' => wp_create_nonce('wp_rest'),
            ],
            rest_url(
                PreviewController::REST_NAMESPACE
                . '/theme-resource/' . rawurlencode($context->library->packageId->value())
                . '/' . rawurlencode($context->library->descriptor->id->value)
                . '/' . rawurlencode($context->block->id->value)
            ),
        );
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
        // WordPress 6.4+ replaces the deprecated print_emoji_styles() callback
        // with an enqueued stylesheet. Enqueue it before printing styles, then
        // remove the legacy front-end callback in case is_admin() selected the
        // admin hook inside wp_enqueue_emoji_styles().
        if (function_exists('wp_enqueue_emoji_styles')) {
            wp_enqueue_emoji_styles();
            if (function_exists('remove_action')) {
                remove_action('wp_print_styles', 'print_emoji_styles');
            }
        }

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
            . '<script>(function(){const send=function(){parent.postMessage({type:"tcl-preview-height",height:Math.max(document.documentElement.scrollHeight,document.body.scrollHeight)},window.location.origin);};new ResizeObserver(send).observe(document.documentElement);window.addEventListener("load",send);send();})();</script>'
            . '</body></html>';
    }
}
