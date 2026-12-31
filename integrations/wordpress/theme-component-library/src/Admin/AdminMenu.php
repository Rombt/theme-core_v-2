<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Admin;

final readonly class AdminMenu
{
    public const PAGE_SLUG = 'theme-component-library';
    public const CAPABILITY = 'read';

    public function __construct(private CatalogPage $page)
    {
    }

    public function register(): void
    {
        add_action('admin_menu', function (): void {
            add_menu_page(
                __('Component Library', 'theme-component-library'),
                __('Component Library', 'theme-component-library'),
                self::CAPABILITY,
                self::PAGE_SLUG,
                [$this->page, 'render'],
                'dashicons-screenoptions',
                59,
            );
        });
    }
}
