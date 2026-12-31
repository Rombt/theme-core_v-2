<?php
/**
 * Plugin Name: Theme Component Library
 * Description: Read-only WordPress administration catalog for Theme Core v2 component libraries.
 * Version: 0.1.0
 * Requires PHP: 8.4
 * Requires at least: 6.5
 * License: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary;

if (!defined('ABSPATH')) {
    exit;
}

define('THEME_COMPONENT_LIBRARY_VERSION', '0.1.0');
define('THEME_COMPONENT_LIBRARY_FILE', __FILE__);
define('THEME_COMPONENT_LIBRARY_PATH', __DIR__);

require_once __DIR__ . '/src/Plugin.php';

add_action('plugins_loaded', static function (): void {
    (new Plugin())->register();
});
