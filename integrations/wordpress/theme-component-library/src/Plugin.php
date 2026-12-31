<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary;

use Rombt\ThemeComponentLibrary\Admin\AdminMenu;
use Rombt\ThemeComponentLibrary\Admin\CatalogPage;
use Rombt\ThemeComponentLibrary\Api\CoreCatalogProvider;
use Rombt\ThemeComponentLibrary\Catalog\CatalogPresenter;
use Rombt\ThemeComponentLibraryBridge\Bridge;
use Rombt\ThemeCoreRuntimeHost\RuntimeHost;

final class Plugin
{
    private bool $registered = false;

    public function register(): void
    {
        if ($this->registered) {
            return;
        }

        $this->registered = true;
        spl_autoload_register([$this, 'autoload']);

        require_once __DIR__ . '/Bridge/Bridge.php';
        require_once __DIR__ . '/RuntimeHost/RuntimePublisher.php';
        require_once __DIR__ . '/RuntimeHost/RuntimeHost.php';

        add_action(
            Bridge::RUNTIME_READY_ACTION,
            static function (mixed $runtime): void {
                (new Bridge())->registerRuntime($runtime);
            },
            10,
            1,
        );

        $provider = new CoreCatalogProvider();
        $page = new CatalogPage($provider, new CatalogPresenter());
        (new AdminMenu($page))->register();

        add_action('admin_init', static function (): void {
            if (!current_user_can('read')) {
                return;
            }

            $page = isset($_GET['page']) && is_string($_GET['page'])
                ? sanitize_key(wp_unslash($_GET['page']))
                : '';

            if ($page !== AdminMenu::PAGE_SLUG) {
                return;
            }

            if (!defined('THEME_CORE_ROOT') || !is_string(THEME_CORE_ROOT) || trim(THEME_CORE_ROOT) === '') {
                add_action('admin_notices', static function (): void {
                    echo '<div class="notice notice-error"><p>';
                    echo esc_html('Theme Component Library: define THEME_CORE_ROOT in wp-config.php.');
                    echo '</p></div>';
                });
                return;
            }

            try {
                (new RuntimeHost(THEME_CORE_ROOT))->boot();
            } catch (\Throwable $exception) {
                error_log('Theme Component Library Runtime Host failed: ' . $exception->getMessage());
                add_action('admin_notices', static function (): void {
                    echo '<div class="notice notice-error"><p>';
                    echo esc_html('Theme Component Library could not initialize the catalog. Check the PHP error log.');
                    echo '</p></div>';
                });
            }
        }, 5);
    }

    public function autoload(string $class): void
    {
        $prefix = __NAMESPACE__ . '\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
}
