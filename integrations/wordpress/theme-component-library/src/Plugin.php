<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary;

use Rombt\ThemeComponentLibrary\Admin\AdminMenu;
use Rombt\ThemeComponentLibrary\Admin\CatalogPage;
use Rombt\ThemeComponentLibrary\Api\CoreCatalogProvider;
use Rombt\ThemeComponentLibrary\Catalog\CatalogPresenter;
use Rombt\ThemeComponentLibrary\Preview\PreviewController;
use Rombt\ThemeComponentLibrary\Preview\PreviewReadOnlyGuard;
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
        (new PreviewController(new \Rombt\ThemeComponentLibrary\Api\CorePreviewProvider()))->register();

        add_action('admin_init', static function (): void {
            if (!current_user_can(AdminMenu::CAPABILITY)) {
                return;
            }

            $page = isset($_GET['page']) && is_string($_GET['page'])
                ? sanitize_key(wp_unslash($_GET['page']))
                : '';

            if ($page === AdminMenu::PAGE_SLUG) {
                self::bootRuntime(true);
            }
        }, 5);

        add_action('rest_api_init', static function (): void {
            $route = isset($_GET['rest_route']) && is_string($_GET['rest_route'])
                ? sanitize_text_field(wp_unslash($_GET['rest_route']))
                : '';
            $requestUri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])
                ? $_SERVER['REQUEST_URI']
                : '';

            $previewRoutes = ['/preview/', '/resource/', '/theme-resource/'];
            $isPreviewRequest = false;
            foreach ($previewRoutes as $previewRoute) {
                if (
                    str_contains($route, '/theme-component-library/v1' . $previewRoute)
                    || str_contains($requestUri, '/theme-component-library/v1' . $previewRoute)
                ) {
                    $isPreviewRequest = true;
                    break;
                }
            }

            if (!$isPreviewRequest) {
                return;
            }

            self::bootRuntime(false);
        }, 20);
    }

    private static function bootRuntime(bool $showNotice): void
    {
        $configPath = dirname(__DIR__) . '/config.php';
        if (!is_file($configPath)) {
            if ($showNotice) {
                self::showConfigurationNotice();
            }
            return;
        }

        $config = require $configPath;
        $themeCoreRoot = is_array($config) ? ($config['theme_core_root'] ?? null) : null;
        if (!is_string($themeCoreRoot) || trim($themeCoreRoot) === '') {
            if ($showNotice) {
                self::showConfigurationNotice();
            }
            return;
        }

        try {
            (new PreviewReadOnlyGuard())->run(
                static function () use ($themeCoreRoot): void {
                    (new RuntimeHost($themeCoreRoot))->boot();
                },
            );
        } catch (\Throwable $exception) {
            error_log('Theme Component Library Runtime Host failed: ' . $exception->getMessage());
            if ($showNotice) {
                add_action('admin_notices', static function (): void {
                    echo '<div class="notice notice-error"><p>';
                    echo esc_html('Theme Component Library could not initialize the catalog. Check the PHP error log.');
                    echo '</p></div>';
                });
            }
        }
    }

    private static function showConfigurationNotice(): void
    {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            echo esc_html('Theme Component Library: set theme_core_root in the plugin config.php file.');
            echo '</p></div>';
        });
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
