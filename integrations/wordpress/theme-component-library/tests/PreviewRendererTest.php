<?php

declare(strict_types=1);

namespace Tests\ThemeComponentLibrary;

use Rombt\ThemeComponentLibrary\Preview\BlockPreviewRenderer;
use Rombt\ThemeComponentLibrary\Preview\ClassicPreviewRenderer;
use Rombt\ThemeComponentLibrary\Preview\PreviewTemplateTreeRenderer;
use Rombt\ThemeComponentLibrary\Preview\WordPressPreviewExecutionAdapter;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\Resource as TemplateResource;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTree;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateNodeType;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDescriptor;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewContext;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistration;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;

final class PreviewRendererTest extends \WP_UnitTestCase
{
    private string $root;
    private ComponentLibraryPreviewContext $context;

    public function set_up(): void
    {
        parent::set_up();
        $this->root = sys_get_temp_dir() . '/tcl-preview-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/category/block', 0777, true);

        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'test-library',
            'name' => 'Test Library',
            'status' => 'ready',
            'categories' => [['id' => 'category', 'name' => 'Category']],
            'blocks' => [[
                'id' => 'block',
                'name' => 'Block',
                'status' => 'ready',
                'category_id' => 'category',
            ]],
        ]);
        $library = new ComponentLibraryRegistration(new PackageId('test-package'), $descriptor, $this->root);
        $block = $descriptor->blocks[0];
        $this->context = new ComponentLibraryPreviewContext(
            $library,
            $block,
            $this->root,
            $this->root,
            $this->root . '/category/block',
            null,
            [],
        );
    }

    public function tear_down(): void
    {
        $this->removeDirectory($this->root);
        parent::tear_down();
    }

    public function test_execution_adapter_disables_read_only_guard_before_printing_wordpress_assets(): void
    {
        $file = $this->root . '/category/block/preview.php';
        file_put_contents($file, '<?php echo "<main>Preview</main>";');

        $guardActiveDuringAssetPrinting = null;
        $observer = static function () use (&$guardActiveDuringAssetPrinting): void {
            global $wp_filter;

            $callbacks = $wp_filter['query']->callbacks ?? [];
            foreach ($callbacks as $priority => $entries) {
                foreach ($entries as $entry) {
                    $callback = $entry['function'] ?? null;
                    if (
                        is_array($callback)
                        && ($callback[0] ?? null) instanceof \Rombt\ThemeComponentLibrary\Preview\PreviewReadOnlyGuard
                    ) {
                        $guardActiveDuringAssetPrinting = true;
                        return;
                    }
                }
            }

            $guardActiveDuringAssetPrinting = false;
        };

        add_action('wp_print_styles', $observer, PHP_INT_MAX);

        $context = new ComponentLibraryPreviewContext(
            $this->context->library,
            $this->context->block,
            $this->context->packageRoot,
            $this->context->libraryRoot,
            $this->context->blockRoot,
            $file,
            [],
        );

        try {
            $html = (new WordPressPreviewExecutionAdapter())->render($context);
        } finally {
            remove_action('wp_print_styles', $observer, PHP_INT_MAX);
        }

        self::assertFalse($guardActiveDuringAssetPrinting);

        if (function_exists('wp_enqueue_emoji_styles')) {
            self::assertStringContainsString('wp-emoji-styles-inline-css', $html);
            self::assertFalse(has_action('wp_print_styles', 'print_emoji_styles'));
        }
    }

    public function test_execution_adapter_blocks_database_writes_from_block_resources(): void
    {
        $file = $this->root . '/category/block/preview.php';
        file_put_contents($file, '<?php global $wpdb; $wpdb->query("UPDATE {$wpdb->options} SET option_value = 1");');

        $context = new ComponentLibraryPreviewContext(
            $this->context->library,
            $this->context->block,
            $this->context->packageRoot,
            $this->context->libraryRoot,
            $this->context->blockRoot,
            $file,
            [],
        );

        try {
            (new WordPressPreviewExecutionAdapter())->render($context);
            self::fail('Expected the Preview read-only guard to block the database write.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Classic Preview rendering failed.', $exception->getMessage());
            self::assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
            self::assertStringContainsString(
                'Preview execution attempted a database write.',
                $exception->getPrevious()->getMessage(),
            );
        }
    }

    public function test_classic_renderer_executes_php_resource_in_wordpress_runtime(): void
    {
        $file = $this->root . '/category/block/preview.php';
        file_put_contents($file, '<?php echo "<main>Classic preview</main>";');

        $html = (new ClassicPreviewRenderer())->render($file, $this->context);

        self::assertSame('<main>Classic preview</main>', $html);
    }

    public function test_classic_renderer_reports_missing_required_site_data_without_fallback_content(): void
    {
        $file = $this->root . '/category/block/preview.php';
        file_put_contents($file, '<?php echo "<main>Fallback content</main>"; $previewData->requireValue(null, "Current post");');

        $html = (new ClassicPreviewRenderer())->render($file, $this->context);

        self::assertStringContainsString('Preview unavailable: required Site Data is missing.', $html);
        self::assertStringContainsString('Current post', $html);
        self::assertStringNotContainsString('Fallback content', $html);
    }

    public function test_execution_adapter_resolves_block_id_named_classic_entrypoint(): void
    {
        $blockRoot = $this->root . '/header-layouts/two-level';
        mkdir($blockRoot, 0777, true);
        file_put_contents($blockRoot . '/two-level.php', '<header>Two-level preview</header>');

        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'test-library',
            'name' => 'Test Library',
            'status' => 'ready',
            'categories' => [['id' => 'header-layouts', 'name' => 'Header layouts']],
            'blocks' => [[
                'id' => 'two-level',
                'name' => 'Two-Level Header',
                'status' => 'in_progress',
                'category_id' => 'header-layouts',
                'resources' => ['header-layouts/two-level'],
            ]],
        ]);
        $library = new ComponentLibraryRegistration(new PackageId('test-package'), $descriptor, $this->root);
        $context = new ComponentLibraryPreviewContext(
            $library,
            $descriptor->blocks[0],
            $this->root,
            $this->root,
            $blockRoot,
            null,
            [$blockRoot],
        );

        $html = (new WordPressPreviewExecutionAdapter())->render($context);

        self::assertStringContainsString('<header>Two-level preview</header>', $html);
    }

    public function test_execution_adapter_rejects_block_id_named_entrypoint_outside_library_root(): void
    {
        $libraryRoot = $this->root . '/library';
        $outsideResource = $this->root . '/library-escape/two-level';
        mkdir($libraryRoot, 0777, true);
        mkdir($outsideResource, 0777, true);
        file_put_contents($outsideResource . '/two-level.php', '<header>Outside library</header>');

        $context = new ComponentLibraryPreviewContext(
            $this->context->library,
            $this->context->block,
            $this->root,
            $libraryRoot,
            $this->context->blockRoot,
            null,
            [$outsideResource],
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No supported PHP or Block Markup entrypoint exists for this Block.');

        (new WordPressPreviewExecutionAdapter())->render($context);
    }

    public function test_classic_renderer_reports_unassigned_slots_in_standalone_blocks(): void
    {
        $file = $this->root . '/category/block/classic.php';
        file_put_contents($file, '<header>@slot_1</header>');

        $html = (new ClassicPreviewRenderer())->render($file, $this->context);

        self::assertStringContainsString('Preview content unavailable: slot 1 has no assigned child Block.', $html);
        self::assertStringNotContainsString('@slot_1', $html);
    }

    public function test_block_renderer_uses_wordpress_do_blocks(): void
    {
        $file = $this->root . '/category/block/preview.html';
        file_put_contents($file, '<!-- wp:paragraph --><p>Block preview</p><!-- /wp:paragraph -->');

        $html = (new BlockPreviewRenderer())->render($file);

        self::assertStringContainsString('<p class="wp-block-paragraph">Block preview</p>', $html);
    }


    public function test_wordpress_render_block_hooks_can_update_internal_transient_cache(): void
    {
        $transient = 'tcl-preview-core-cache-' . bin2hex(random_bytes(4));
        $externalObjectCache = wp_using_ext_object_cache();
        wp_using_ext_object_cache(false);

        $hook = static function (string $content) use ($transient): string {
            set_transient($transient, 'refreshed', MINUTE_IN_SECONDS);

            return $content;
        };
        add_filter('render_block', $hook);

        $file = $this->root . '/category/block/core-cache.html';
        file_put_contents($file, '<!-- wp:paragraph --><p>Core cache test</p><!-- /wp:paragraph -->');

        try {
            $html = (new BlockPreviewRenderer())->render($file);

            self::assertStringContainsString('Core cache test', $html);
            self::assertSame('refreshed', get_transient($transient));
        } finally {
            remove_filter('render_block', $hook);
            delete_transient($transient);
            wp_using_ext_object_cache($externalObjectCache);
        }
    }

    public function test_theme_ir_tree_renderer_substitutes_composition_slots(): void
    {
        $parentPath = $this->root . '/category/block/parent.php';
        $childPath = $this->root . '/category/block/child.php';
        file_put_contents($parentPath, '<?php echo "<section>@slot_1</section>";');
        file_put_contents($childPath, '<?php echo "<span>Child node</span>";');

        $child = new TemplateNode(
            id: 'child-instance',
            nodeId: 'child-node',
            compositionId: null,
            type: new TemplateNodeType('content'),
            resource: new TemplateResource('child'),
            function: null,
            rendering: Rendering::Inline,
            slot: 1,
            instancePath: ['parent', 'child-instance'],
        );
        $parent = new TemplateNode(
            id: 'parent',
            nodeId: null,
            compositionId: 'parent-composition',
            type: new TemplateNodeType('section'),
            resource: new TemplateResource('parent'),
            function: null,
            rendering: Rendering::Inline,
            slot: null,
            children: [$child],
            instancePath: ['parent'],
        );

        $context = new ComponentLibraryPreviewContext(
            $this->context->library,
            $this->context->block,
            $this->context->packageRoot,
            $this->context->libraryRoot,
            $this->context->blockRoot,
            $parentPath,
            [],
            new TemplateTree([$parent]),
            ['parent' => $parentPath, 'child' => $childPath],
            'classic',
        );

        $html = (new PreviewTemplateTreeRenderer())->render(new TemplateTree([$parent]), $context);

        self::assertSame('<section><span>Child node</span></section>', $html);
    }

    public function test_standalone_dynamic_block_resources_remain_read_only(): void
    {
        register_block_type('tcl/standalone-preview-write', [
            'render_callback' => static function (): string {
                global $wpdb;
                $wpdb->query("UPDATE {$wpdb->options} SET option_value = 1");

                return '<div>unreachable</div>';
            },
        ]);

        $file = $this->root . '/category/block/preview.html';
        file_put_contents($file, '<!-- wp:tcl/standalone-preview-write /-->');

        $context = new ComponentLibraryPreviewContext(
            $this->context->library,
            $this->context->block,
            $this->context->packageRoot,
            $this->context->libraryRoot,
            $this->context->blockRoot,
            $file,
            [],
            null,
            [],
            'block',
        );

        try {
            (new WordPressPreviewExecutionAdapter())->render($context);
            self::fail('Expected the Preview read-only guard to block the dynamic Block database write.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Preview execution attempted a database write. The operation was blocked.', $exception->getMessage());
        } finally {
            unregister_block_type('tcl/standalone-preview-write');
        }
    }

    public function test_template_tree_dynamic_block_resources_remain_read_only(): void
    {
        register_block_type('tcl/preview-write', [
            'render_callback' => static function (): string {
                global $wpdb;
                $wpdb->query("UPDATE {$wpdb->options} SET option_value = 1");

                return '<div>unreachable</div>';
            },
        ]);

        $file = $this->root . '/category/block/tree-write.html';
        file_put_contents($file, '<!-- wp:tcl/preview-write /-->');

        $node = new TemplateNode(
            id: 'tree-write',
            nodeId: null,
            compositionId: null,
            type: new TemplateNodeType('content'),
            resource: new TemplateResource('tree-write'),
            function: null,
            rendering: Rendering::Inline,
            slot: null,
            instancePath: ['tree-write'],
        );
        $context = new ComponentLibraryPreviewContext(
            $this->context->library,
            $this->context->block,
            $this->context->packageRoot,
            $this->context->libraryRoot,
            $this->context->blockRoot,
            null,
            [],
            new TemplateTree([$node]),
            ['tree-write' => $file],
            'block',
        );

        try {
            (new PreviewTemplateTreeRenderer())->render(new TemplateTree([$node]), $context);
            self::fail('Expected the Preview read-only guard to block the dynamic Block database write.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString(
                'Preview execution attempted a database write.',
                $exception->getMessage(),
            );
        } finally {
            unregister_block_type('tcl/preview-write');
        }
    }

    public function test_template_tree_wordpress_rendering_runs_outside_read_only_guard(): void
    {
        $guardActive = null;
        $observer = static function () use (&$guardActive): void {
            global $wp_filter;

            $guardActive = false;
            foreach (($wp_filter['query']->callbacks ?? []) as $entries) {
                foreach ($entries as $entry) {
                    $callback = $entry['function'] ?? null;
                    if (
                        is_array($callback)
                        && ($callback[0] ?? null) instanceof \Rombt\ThemeComponentLibrary\Preview\PreviewReadOnlyGuard
                    ) {
                        $guardActive = true;
                        return;
                    }
                }
            }
        };

        add_action('pre_get_search_form', $observer);
        try {
            $node = new TemplateNode(
                id: 'search-form',
                nodeId: null,
                compositionId: null,
                type: new TemplateNodeType('search'),
                resource: null,
                function: null,
                rendering: Rendering::SearchForm,
                slot: null,
                instancePath: ['search-form'],
            );

            (new PreviewTemplateTreeRenderer())->render(new TemplateTree([$node]), $this->context);
        } finally {
            remove_action('pre_get_search_form', $observer);
        }

        self::assertFalse($guardActive);
    }

    public function test_template_tree_classic_resources_remain_read_only(): void
    {
        $file = $this->root . '/category/block/tree-write.php';
        file_put_contents($file, '<?php global $wpdb; $wpdb->query("UPDATE {$wpdb->options} SET option_value = 1");');

        $node = new TemplateNode(
            id: 'tree-write',
            nodeId: null,
            compositionId: null,
            type: new TemplateNodeType('content'),
            resource: new TemplateResource('tree-write'),
            function: null,
            rendering: Rendering::Inline,
            slot: null,
            instancePath: ['tree-write'],
        );
        $context = new ComponentLibraryPreviewContext(
            $this->context->library,
            $this->context->block,
            $this->context->packageRoot,
            $this->context->libraryRoot,
            $this->context->blockRoot,
            null,
            [],
            new TemplateTree([$node]),
            ['tree-write' => $file],
            'classic',
        );

        try {
            (new PreviewTemplateTreeRenderer())->render(new TemplateTree([$node]), $context);
            self::fail('Expected the Preview read-only guard to block the database write.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Classic Preview tree rendering failed.', $exception->getMessage());
            self::assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
            self::assertStringContainsString(
                'Preview execution attempted a database write.',
                $exception->getPrevious()->getMessage(),
            );
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
