<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary;

use Rombt\ThemeComponentLibrary\Admin\CatalogPage;
use Rombt\ThemeComponentLibrary\Admin\AdminMenu;
use Rombt\ThemeComponentLibrary\Api\CoreCatalogProvider;
use Rombt\ThemeComponentLibrary\Catalog\CatalogPresenter;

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

        $provider = new CoreCatalogProvider();
        $page = new CatalogPage($provider, new CatalogPresenter());
        (new AdminMenu($page))->register();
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
