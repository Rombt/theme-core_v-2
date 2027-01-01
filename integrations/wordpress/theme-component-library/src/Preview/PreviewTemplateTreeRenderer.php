<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewContext;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTree;
use RuntimeException;
use Throwable;

final readonly class PreviewTemplateTreeRenderer
{
    public function render(TemplateTree $tree, ComponentLibraryPreviewContext $context): string
    {
        $guard = new PreviewDataGuard();
        PreviewDataGuard::activate($guard);

        try {
            $parts = [];
            foreach ($tree->roots() as $root) {
                $parts[] = $this->renderNode($root, $context, $guard);
            }

            $notice = $guard->notice();

            return $notice !== '' ? $notice : implode("\n\n", array_filter($parts, static fn (string $part): bool => $part !== ''));
        } finally {
            PreviewDataGuard::deactivate();
        }
    }

    private function renderNode(
        TemplateNode $node,
        ComponentLibraryPreviewContext $context,
        PreviewDataGuard $guard,
    ): string {
        if ($node->resourceSkipped()) {
            return '';
        }

        $rendering = $node->rendering();
        if ($rendering !== null && $this->isWordPressRendering($rendering)) {
            (new PreviewReadOnlyGuard())->run(
                fn () => $this->loadFunction($node, $context),
            );

            return $this->renderWordPressRendering($node, $rendering, $context);
        }

        (new PreviewReadOnlyGuard())->run(
            fn () => $this->loadFunction($node, $context),
        );
        if ($node->resource() === null) {

            $content = '';
            foreach ($node->children() as $child) {
                if ($child->slot() !== null) {
                    throw new RuntimeException('A structural Preview node cannot assign child slots without a Resource.');
                }
                $content .= $this->renderNode($child, $context, $guard);
            }

            return $content;
        }

        $resourceId = $node->resource()->value();
        $path = $context->themeResourcePaths[$resourceId] ?? null;
        if (!is_string($path) || !is_file($path)) {
            throw new RuntimeException(sprintf('Preview Resource "%s" is unavailable.', $resourceId));
        }

        $children = $this->renderChildren($node, $context, $guard);
        if ($context->architecture === 'classic') {
            $content = (new PreviewReadOnlyGuard())->run(
                fn (): string => $this->includeClassic($path, $node, $context, $guard, $children),
            );

            return $this->replaceSlots($content, $children);
        }

        $markup = file_get_contents($path);
        if (!is_string($markup)) {
            throw new RuntimeException(sprintf('Block Markup Resource "%s" could not be read.', $resourceId));
        }

        $markup = $this->replaceSlots($markup, $children);

        return (new PreviewDynamicBlockReadOnlyGuard())->run(
            static fn (): string => function_exists('do_blocks') ? do_blocks($markup) : $markup,
        );
    }

    /**
     * @return array<int, string>
     */
    private function renderChildren(
        TemplateNode $parent,
        ComponentLibraryPreviewContext $context,
        PreviewDataGuard $guard,
    ): array {
        $children = [];
        foreach ($parent->children() as $child) {
            if ($child->slot() === null) {
                throw new RuntimeException(sprintf('Preview child "%s" has no slot assignment.', $child->id()));
            }
            $children[$child->slot()][] = $this->renderNode($child, $context, $guard);
        }

        $result = [];
        foreach ($children as $slot => $contents) {
            $result[$slot] = implode('', $contents);
        }

        return $result;
    }

    /**
     * @param array<int, string> $children
     */
    private function replaceSlots(string $content, array $children): string
    {
        $counts = [];
        if (preg_match_all('/@slot_(\d+)(?!\d)/', $content, $matches) !== false) {
            foreach ($matches[1] as $slot) {
                $counts[(int) $slot] = ($counts[(int) $slot] ?? 0) + 1;
            }
        }

        foreach ($children as $slot => $childContent) {
            if (($counts[$slot] ?? 0) !== 1) {
                throw new RuntimeException(sprintf('Preview Resource must declare slot "@slot_%s" exactly once.', $slot));
            }
            $content = preg_replace_callback(
                '/@slot_' . preg_quote((string) $slot, '/') . '(?!\\d)/',
                static fn (array $matches): string => $childContent,
                $content,
                1,
            ) ?? $content;
        }

        return preg_replace('/@slot_\d+(?!\d)/', '', $content) ?? $content;
    }

    /**
     * @param array<int, string> $children
     */
    private function includeClassic(
        string $path,
        TemplateNode $node,
        ComponentLibraryPreviewContext $context,
        PreviewDataGuard $guard,
        array $children,
    ): string {
        ob_start();
        try {
            (static function (
                string $__file,
                TemplateNode $node,
                ComponentLibraryPreviewContext $context,
                PreviewDataGuard $previewData,
                array $children,
            ): void {
                $block = $context->block;
                $packageRoot = $context->packageRoot;
                $libraryRoot = $context->libraryRoot;
                require $__file;
            })($path, $node, $context, $guard, $children);

            return (string) ob_get_contents();
        } catch (Throwable $exception) {
            throw new RuntimeException('Classic Preview tree rendering failed.', 0, $exception);
        } finally {
            ob_end_clean();
        }
    }

    private function isWordPressRendering(Rendering $rendering): bool
    {
        return in_array($rendering, [
            Rendering::Header,
            Rendering::Footer,
            Rendering::Sidebar,
            Rendering::SearchForm,
            Rendering::TemplatePart,
            Rendering::Comments,
        ], true);
    }

    private function renderWordPressRendering(
        TemplateNode $node,
        Rendering $rendering,
        ComponentLibraryPreviewContext $context,
    ): string {
        if ($context->architecture === 'block') {
            $slug = $node->destination() ?? $node->resource()?->value();
            $markup = match ($rendering) {
                Rendering::Header, Rendering::Footer, Rendering::Sidebar, Rendering::TemplatePart =>
                    $slug !== null ? '<!-- wp:template-part {"slug":' . wp_json_encode($this->normalizeTemplateSlug($slug)) . '} /-->' : '',
                Rendering::SearchForm => '<!-- wp:search /-->',
                Rendering::Comments => '<!-- wp:comments /-->',
                default => '',
            };

            return $markup !== ''
                ? (new PreviewDynamicBlockReadOnlyGuard())->run(
                    static fn (): string => function_exists('do_blocks') ? do_blocks($markup) : $markup,
                )
                : $markup;
        }

        ob_start();
        try {
            switch ($rendering) {
                case Rendering::Header:
                    if (function_exists('get_header')) {
                        get_header();
                    }
                    break;
                case Rendering::Footer:
                    if (function_exists('get_footer')) {
                        get_footer();
                    }
                    break;
                case Rendering::Sidebar:
                    if (function_exists('get_sidebar')) {
                        get_sidebar();
                    }
                    break;
                case Rendering::SearchForm:
                    if (function_exists('get_search_form')) {
                        get_search_form();
                    }
                    break;
                case Rendering::TemplatePart:
                    $slug = $node->destination() ?? $node->resource()?->value();
                    if ($slug !== null && function_exists('get_template_part')) {
                        get_template_part($this->normalizeTemplateSlug($slug));
                    }
                    break;
                case Rendering::Comments:
                    if (function_exists('comments_template')) {
                        comments_template();
                    }
                    break;
            }

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function normalizeTemplateSlug(string $slug): string
    {
        $slug = preg_replace('/\\.php$/i', '', trim($slug)) ?? trim($slug);

        return str_replace('_', '-', $slug);
    }

    private function loadFunction(TemplateNode $node, ComponentLibraryPreviewContext $context): void
    {
        if ($node->function() === null || !$node->function()->enabled() || $node->nodeId() === null) {
            return;
        }

        $path = $context->themeFunctionPaths[$node->nodeId()] ?? null;
        if (!is_string($path) || !is_file($path)) {
            throw new RuntimeException(sprintf('Enabled function resource for Node "%s" is unavailable.', $node->nodeId()));
        }

        require_once $path;
    }
}
