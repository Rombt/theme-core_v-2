<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Admin;

use Rombt\ThemeComponentLibrary\Api\CoreCatalogProvider;
use Rombt\ThemeComponentLibrary\Catalog\CatalogPresenter;

final readonly class CatalogPage
{
    private const STATUSES = ['experimental', 'in_progress', 'ready', 'deprecated'];

    public function __construct(
        private CoreCatalogProvider $provider,
        private CatalogPresenter $presenter,
    ) {
    }

    public function render(): void
    {
        if (!current_user_can(AdminMenu::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to view the component catalog.', 'theme-component-library'));
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Component Library', 'theme-component-library') . '</h1>';

        if (!$this->provider->isCompatibleApiLoaded()) {
            $this->notice(
                __('Theme Core v2 public Component Library API is not available. The catalog is inactive; the site remains unaffected.', 'theme-component-library'),
                'warning',
            );
            echo '</div>';
            return;
        }

        $catalog = $this->provider->catalog();
        if ($catalog === null) {
            $this->notice(
                __('Theme Core v2 is loaded, but no compatible catalog provider is registered.', 'theme-component-library'),
                'warning',
            );
            echo '</div>';
            return;
        }

        $libraries = $this->presenter->present($catalog);
        if ($libraries === []) {
            echo '<p>' . esc_html__('No component libraries are registered.', 'theme-component-library') . '</p>';
            echo '</div>';
            return;
        }

        $libraryStatus = $this->selectedLibraryStatus();
        $statusLibraries = array_values(array_filter(
            $libraries,
            static fn (array $library): bool => $library['status'] === $libraryStatus,
        ));
        $selectedKey = $this->queryString('library');
        $selected = null;
        foreach ($statusLibraries as $library) {
            if ($library['key'] === $selectedKey) {
                $selected = $library;
                break;
            }
        }

        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__('Library statuses', 'theme-component-library') . '">';
        foreach (self::STATUSES as $value) {
            $url = add_query_arg(
                ['page' => AdminMenu::PAGE_SLUG, 'library_status' => $value],
                admin_url('admin.php'),
            );
            $class = $value === $libraryStatus ? 'nav-tab nav-tab-active' : 'nav-tab';
            $count = count(array_filter(
                $libraries,
                static fn (array $library): bool => $library['status'] === $value,
            ));
            echo '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '">';
            echo esc_html($this->statusLabel($value)) . ' <span class="count">(' . esc_html((string) $count) . ')</span>';
            echo '</a>';
        }
        echo '</nav>';

        if ($statusLibraries === []) {
            echo '<p>' . esc_html__('No libraries have this status.', 'theme-component-library') . '</p>';
            echo '</div>';
            return;
        }

        echo '<div class="tcl-layout" style="display:grid;grid-template-columns:minmax(220px, 1fr) minmax(0, 3fr);gap:24px;max-width:1200px">';
        echo '<nav aria-label="' . esc_attr__('Component libraries', 'theme-component-library') . '">';
        echo '<h2>' . esc_html__('Libraries', 'theme-component-library') . '</h2><ul>';

        foreach ($statusLibraries as $library) {
            $url = add_query_arg(
                ['page' => AdminMenu::PAGE_SLUG, 'library_status' => $libraryStatus, 'library' => $library['key']],
                admin_url('admin.php'),
            );
            echo '<li><a href="' . esc_url($url) . '">' . esc_html($library['name']) . '</a> ';
            $this->status($library['status']);
            echo '<br><small>' . esc_html($library['package_id']) . '</small></li>';
        }

        echo '</ul></nav><main>';

        if ($selected === null) {
            echo '<p>' . esc_html__('Select a library to browse its categories and blocks.', 'theme-component-library') . '</p>';
            echo '</main></div></div>';
            return;
        }

        echo '<h2>' . esc_html($selected['name']) . '</h2>';
        if ($selected['description'] !== null) {
            echo '<p>' . esc_html($selected['description']) . '</p>';
        }
        echo '<p>' . esc_html__('Package:', 'theme-component-library') . ' ' . esc_html($selected['package_id']) . ' ';
        $this->status($selected['status']);
        echo '</p>';

        if ($selected['status'] !== 'ready') {
            $this->notice(
                __('This library is not published. Its contents are available for development and preview only; its blocks are not available for use.', 'theme-component-library'),
                'warning',
            );
        }

        $categoryId = $this->queryString('category');
        $search = $this->queryString('s');
        $status = $this->selectedStatus($libraryStatus);

        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '">';
        echo '<input type="hidden" name="page" value="' . esc_attr(AdminMenu::PAGE_SLUG) . '">';
        echo '<input type="hidden" name="library_status" value="' . esc_attr($libraryStatus) . '">';
        echo '<input type="hidden" name="library" value="' . esc_attr($selected['key']) . '">';
        echo '<label for="tcl-search">' . esc_html__('Search blocks', 'theme-component-library') . '</label> ';
        echo '<input id="tcl-search" type="search" name="s" value="' . esc_attr($search) . '"> ';
        echo '<label for="tcl-status">' . esc_html__('Status', 'theme-component-library') . '</label> ';
        echo '<select id="tcl-status" name="status">';
        foreach (['ready', 'experimental', 'in_progress', 'deprecated', 'all'] as $value) {
            echo '<option value="' . esc_attr($value) . '"' . selected($status, $value, false) . '>' . esc_html($this->statusLabel($value)) . '</option>';
        }
        echo '</select> <button class="button button-primary" type="submit">' . esc_html__('Filter', 'theme-component-library') . '</button>';
        echo '</form>';

        echo '<h3>' . esc_html__('Categories', 'theme-component-library') . '</h3><ul>';
        foreach ($selected['categories'] as $category) {
            $count = $this->countCategoryBlocks($selected['blocks'], $category['id'], $status, $search);
            $url = add_query_arg(
                ['page' => AdminMenu::PAGE_SLUG, 'library_status' => $libraryStatus, 'library' => $selected['key'], 'category' => $category['id']],
                admin_url('admin.php'),
            );
            echo '<li>';
            if ($count > 0) {
                echo '<a href="' . esc_url($url) . '">' . esc_html($category['name']) . '</a>';
            } else {
                echo '<span aria-disabled="true">' . esc_html($category['name']) . '</span>';
            }
            echo ' (' . esc_html((string) $count) . ')';
            if ($category['description'] !== null) {
                echo '<br><small>' . esc_html($category['description']) . '</small>';
            }
            echo '</li>';
        }
        echo '</ul>';

        echo '<h3>' . esc_html__('Blocks', 'theme-component-library') . '</h3>';
        $visible = array_filter(
            $selected['blocks'],
            fn (array $block): bool => ($categoryId === '' || $block['category_id'] === $categoryId)
                && $this->matchesStatus($block['status'], $status)
                && $this->matchesSearch($block, $search),
        );

        if ($visible === []) {
            echo '<p>' . esc_html__('No blocks match the selected filters.', 'theme-component-library') . '</p>';
        }

        foreach ($visible as $block) {
            echo '<article style="border:1px solid #c3c4c7;padding:16px;margin:16px 0;background:#fff">';
            echo '<h4>' . esc_html($block['name']) . '</h4>';
            if ($block['description'] !== null) {
                echo '<p>' . esc_html($block['description']) . '</p>';
            }
            echo '<p>' . esc_html__('Status:', 'theme-component-library') . ' ';
            $this->status($block['status']);
            echo '</p>';

            $previewUrl = add_query_arg(
                ['_wpnonce' => wp_create_nonce('wp_rest')],
                rest_url(
                    \\Rombt\\ThemeComponentLibrary\\Preview\\PreviewController::REST_NAMESPACE
                    . '/preview/' . rawurlencode($selected['package_id'])
                    . '/' . rawurlencode($selected['id'])
                    . '/' . rawurlencode($block['id'])
                ),
            );
            echo '<iframe class="tcl-block-preview" loading="lazy" title="'
                . esc_attr(sprintf(__('Preview: %s', 'theme-component-library'), $block['name']))
                . '" src="' . esc_url($previewUrl)
                . '" sandbox="allow-scripts allow-same-origin" style="display:block;width:100%;min-height:180px;max-height:900px;border:1px solid #c3c4c7;background:#fff;margin:12px 0;overflow:auto"></iframe>';

            if ($block['variants'] !== []) {
                echo '<h5>' . esc_html__('Variants', 'theme-component-library') . '</h5><ul>';
                foreach ($block['variants'] as $variant) {
                    echo '<li>' . esc_html($variant['name']);
                    if ($variant['status'] !== null) {
                        echo ' — ' . esc_html($this->statusLabel($variant['status']));
                    }
                    if ($variant['description'] !== null) {
                        echo '<br><small>' . esc_html($variant['description']) . '</small>';
                    }
                    echo '</li>';
                }
                echo '</ul>';
            }

            echo '</article>';
        }

        echo '</main></div></div>';
        echo '<script>(function(){window.addEventListener("message",function(event){if(event.origin!==window.location.origin||!event.data||event.data.type!=="tcl-preview-height"||!Number.isFinite(event.data.height)){return;}document.querySelectorAll(".tcl-block-preview").forEach(function(frame){if(frame.contentWindow===event.source){frame.style.height=Math.max(180,Math.min(900,Math.ceil(event.data.height)))+"px";}});});})();</script>';
    }

    private function queryString(string $key): string
    {
        $value = $_GET[$key] ?? '';
        if (!is_string($value)) {
            return '';
        }

        return sanitize_text_field(wp_unslash($value));
    }

    private function selectedLibraryStatus(): string
    {
        $status = $this->queryString('library_status');
        return in_array($status, self::STATUSES, true) ? $status : 'ready';
    }

    private function selectedStatus(string $libraryStatus): string
    {
        $status = $this->queryString('status');
        $default = $libraryStatus === 'ready' ? 'ready' : 'all';

        return in_array($status, [...self::STATUSES, 'all'], true) ? $status : $default;
    }

    private function matchesStatus(string $blockStatus, string $filter): bool
    {
        if ($filter === 'all') {
            return $blockStatus !== 'deprecated';
        }

        return $blockStatus === $filter;
    }

    /** @param array{id:string,name:string,description:?string,status:string,category_id:string,variants:array} $block */
    private function matchesSearch(array $block, string $search): bool
    {
        if ($search === '') {
            return true;
        }

        $needle = function_exists('mb_strtolower') ? mb_strtolower($search) : strtolower($search);
        $name = function_exists('mb_strtolower') ? mb_strtolower($block['name']) : strtolower($block['name']);
        $description = function_exists('mb_strtolower')
            ? mb_strtolower($block['description'] ?? '')
            : strtolower($block['description'] ?? '');

        return str_contains($name, $needle) || str_contains($description, $needle);
    }

    /** @param list<array{id:string,name:string,description:?string,status:string,category_id:string,variants:array}> $blocks */
    private function countCategoryBlocks(array $blocks, string $categoryId, string $status, string $search): int
    {
        return count(array_filter(
            $blocks,
            fn (array $block): bool => $block['category_id'] === $categoryId
                && $this->matchesStatus($block['status'], $status)
                && $this->matchesSearch($block, $search),
        ));
    }

    private function status(string $status): void
    {
        echo '<span class="tcl-status tcl-status-' . esc_attr($status) . '">' . esc_html($this->statusLabel($status)) . '</span>';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'ready' => __('Ready', 'theme-component-library'),
            'experimental' => __('Experimental', 'theme-component-library'),
            'in_progress' => __('In progress', 'theme-component-library'),
            'deprecated' => __('Deprecated', 'theme-component-library'),
            'all' => __('All except deprecated', 'theme-component-library'),
            default => __('Unknown', 'theme-component-library'),
        };
    }

    private function notice(string $message, string $type): void
    {
        echo '<div class="notice notice-' . esc_attr($type) . '"><p>' . esc_html($message) . '</p></div>';
    }
}
