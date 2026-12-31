<?php

declare(strict_types=1);

namespace Tests\ThemeComponentLibrary;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDescriptor;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistration;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistry;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeComponentLibrary\Admin\AdminMenu;
use Rombt\ThemeComponentLibrary\Admin\CatalogPage;
use Rombt\ThemeComponentLibrary\Api\CoreCatalogProvider;
use Rombt\ThemeComponentLibrary\Catalog\CatalogPresenter;

final class CatalogPluginTest extends \WP_UnitTestCase
{
    public function tear_down(): void
    {
        remove_all_filters(CoreCatalogProvider::CATALOG_FILTER);
        $_GET = [];
        wp_set_current_user(0);
        parent::tear_down();
    }

    public function test_provider_returns_null_when_no_catalog_provider_is_registered(): void
    {
        $provider = new CoreCatalogProvider();

        $this->assertTrue($provider->isCompatibleApiLoaded());
        $this->assertNull($provider->catalog());
    }

    public function test_provider_rejects_an_object_that_does_not_implement_the_core_interface(): void
    {
        add_filter(CoreCatalogProvider::CATALOG_FILTER, static fn () => new \stdClass());

        $this->assertNull((new CoreCatalogProvider())->catalog());
    }

    public function test_provider_accepts_the_public_core_catalog_interface(): void
    {
        $catalog = new ComponentLibraryRegistry();
        add_filter(CoreCatalogProvider::CATALOG_FILTER, static fn () => $catalog);

        $this->assertSame($catalog, (new CoreCatalogProvider())->catalog());
    }

    public function test_presenter_maps_package_identity_and_groups_variants_by_block(): void
    {
        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'headers',
            'name' => 'Headers',
            'status' => 'ready',
            'categories' => [
                ['id' => 'classic', 'name' => 'Classic'],
                ['id' => 'modern', 'name' => 'Modern'],
            ],
            'blocks' => [
                ['id' => 'header-main', 'name' => 'Main header', 'status' => 'ready', 'category_id' => 'classic'],
                ['id' => 'header-minimal', 'name' => 'Minimal header', 'status' => 'experimental', 'category_id' => 'modern'],
            ],
            'variants' => [
                ['id' => 'wide', 'block_id' => 'header-main', 'name' => 'Wide', 'status' => 'ready'],
                ['id' => 'compact', 'block_id' => 'header-main', 'name' => 'Compact'],
            ],
        ]);

        $catalog = new ComponentLibraryRegistry([
            new ComponentLibraryRegistration(new PackageId('lusoria'), $descriptor),
        ]);
        $result = (new CatalogPresenter())->present($catalog);

        $this->assertCount(1, $result);
        $this->assertSame('lusoria/headers', $result[0]['key']);
        $this->assertSame('classic', $result[0]['blocks'][0]['category_id']);
        $this->assertCount(2, $result[0]['blocks'][0]['variants']);
        $this->assertSame('ready', $result[0]['blocks'][0]['variants'][0]['status']);
        $this->assertNull($result[0]['blocks'][0]['variants'][1]['status']);
    }

    public function test_presenter_preserves_identical_library_ids_from_different_packages(): void
    {
        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'shared',
            'name' => 'Shared library',
            'status' => 'ready',
        ]);
        $catalog = new ComponentLibraryRegistry([
            new ComponentLibraryRegistration(new PackageId('package-one'), $descriptor),
            new ComponentLibraryRegistration(new PackageId('package-two'), $descriptor),
        ]);

        $result = (new CatalogPresenter())->present($catalog);

        $this->assertCount(2, $result);
        $this->assertSame(['package-one/shared', 'package-two/shared'], array_column($result, 'key'));
    }

    public function test_catalog_page_escapes_untrusted_descriptor_text(): void
    {
        $userId = self::factory()->user->create([
            'role' => 'administrator',
            'user_login' => 'tcl-admin-' . substr(str_replace('-', '', wp_generate_uuid4()), 0, 12),
        ]);
        wp_set_current_user($userId);

        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'headers',
            'name' => '<script>alert(1)</script>',
            'status' => 'ready',
            'categories' => [
                ['id' => 'classic', 'name' => '<img src=x onerror=alert(1)>'],
            ],
            'blocks' => [
                [
                    'id' => 'header-main',
                    'name' => '<script>block()</script>',
                    'description' => '<b>untrusted</b>',
                    'status' => 'ready',
                    'category_id' => 'classic',
                ],
            ],
        ]);
        $catalog = new ComponentLibraryRegistry([
            new ComponentLibraryRegistration(new PackageId('fixture'), $descriptor),
        ]);
        add_filter(CoreCatalogProvider::CATALOG_FILTER, static fn () => $catalog);

        $_GET = ['library' => 'fixture/headers'];
        ob_start();
        (new CatalogPage(new CoreCatalogProvider(), new CatalogPresenter()))->render();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $output);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $output);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $output);
        $this->assertStringNotContainsString('<b>untrusted</b>', $output);
    }

    public function test_status_and_search_filters_select_the_expected_blocks(): void
    {
        $userId = self::factory()->user->create([
            'role' => 'administrator',
            'user_login' => 'tcl-filter-' . substr(str_replace('-', '', wp_generate_uuid4()), 0, 12),
        ]);
        wp_set_current_user($userId);

        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'headers',
            'name' => 'Headers',
            'status' => 'ready',
            'categories' => [['id' => 'classic', 'name' => 'Classic']],
            'blocks' => [
                ['id' => 'header-ready', 'name' => 'Ready header', 'status' => 'ready', 'category_id' => 'classic'],
                ['id' => 'header-experimental', 'name' => 'Experimental minimal', 'status' => 'experimental', 'category_id' => 'classic'],
            ],
        ]);
        $catalog = new ComponentLibraryRegistry([
            new ComponentLibraryRegistration(new PackageId('fixture'), $descriptor),
        ]);
        add_filter(CoreCatalogProvider::CATALOG_FILTER, static fn () => $catalog);

        $_GET = ['library' => 'fixture/headers', 'status' => 'experimental', 's' => 'minimal'];
        ob_start();
        (new CatalogPage(new CoreCatalogProvider(), new CatalogPresenter()))->render();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('Experimental minimal', $output);
        $this->assertStringNotContainsString('Ready header', $output);
    }

    public function test_library_status_tabs_group_libraries_and_allow_browsing_non_ready_contents(): void
    {
        $userId = self::factory()->user->create([
            'role' => 'administrator',
            'user_login' => 'tcl-tabs-' . substr(str_replace('-', '', wp_generate_uuid4()), 0, 12),
        ]);
        wp_set_current_user($userId);

        $ready = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'published',
            'name' => 'Published library',
            'status' => 'ready',
        ]);
        $development = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'development',
            'name' => 'Development library',
            'description' => 'Work in progress',
            'status' => 'in_progress',
            'categories' => [['id' => 'headers', 'name' => 'Headers']],
            'blocks' => [[
                'id' => 'header-draft',
                'name' => 'Draft header',
                'status' => 'in_progress',
                'category_id' => 'headers',
            ]],
        ]);
        $catalog = new ComponentLibraryRegistry([
            new ComponentLibraryRegistration(new PackageId('fixture'), $ready),
            new ComponentLibraryRegistration(new PackageId('fixture'), $development),
        ]);
        add_filter(CoreCatalogProvider::CATALOG_FILTER, static fn () => $catalog);

        $_GET = ['library_status' => 'in_progress', 'library' => 'fixture/development'];
        ob_start();
        (new CatalogPage(new CoreCatalogProvider(), new CatalogPresenter()))->render();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('In progress <span class="count">(1)</span>', $output);
        $this->assertStringContainsString('Ready <span class="count">(1)</span>', $output);
        $this->assertStringContainsString('Development library', $output);
        $this->assertStringContainsString('Headers', $output);
        $this->assertStringContainsString('Draft header', $output);
        $this->assertStringContainsString('available for development and preview only', $output);
        $this->assertStringNotContainsString('Published library</a>', $output);
    }

    public function test_admin_menu_is_registered_with_read_capability(): void
    {
        do_action('admin_menu');

        $menu = $GLOBALS['menu'] ?? [];
        $entry = null;
        foreach ($menu as $item) {
            if (($item[2] ?? null) === AdminMenu::PAGE_SLUG) {
                $entry = $item;
                break;
            }
        }

        $this->assertNotNull($entry);
        $this->assertSame(AdminMenu::CAPABILITY, $entry[1]);
    }
}
