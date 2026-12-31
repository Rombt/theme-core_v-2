<?php
/**
 * Plugin Name: Theme Core Component Library Runtime Host
 * Description: Initializes the existing Theme Core Composition Runtime for the WordPress admin request and publishes it to the Component Library Bridge.
 * Version: 0.1.0
 * Requires PHP: 8.4
 * Requires at least: 6.5
 * License: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Rombt\ThemeCoreRuntimeHost;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/src/RuntimePublisher.php';
require_once __DIR__ . '/src/RuntimeHost.php';

add_action('plugins_loaded', static function (): void {
    if (!function_exists('is_admin') || !is_admin()) {
        return;
    }

    if (!function_exists('current_user_can') || !current_user_can('read')) {
        return;
    }

    $page = isset($_GET['page']) && is_string($_GET['page'])
        ? sanitize_key(wp_unslash($_GET['page']))
        : '';
    if ($page !== 'theme-component-library') {
        return;
    }

    if (!defined('THEME_CORE_ROOT') || !is_string(THEME_CORE_ROOT) || trim(THEME_CORE_ROOT) === '') {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            echo esc_html('Theme Core Component Library Runtime Host: define THEME_CORE_ROOT in wp-config.php.');
            echo '</p></div>';
        });
        return;
    }

    try {
        (new RuntimeHost(THEME_CORE_ROOT))->boot();
    } catch (\Throwable $exception) {
        error_log('Theme Core Component Library Runtime Host failed: ' . $exception->getMessage());
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            echo esc_html('Theme Core Component Library Runtime Host could not initialize the catalog. Check the PHP error log.');
            echo '</p></div>';
        });
    }
}, 5);
