<?php

/**
 * Plugin Name: Theme Core Component Library Bridge
 * Description: Exposes the initialized Theme Core v2 Component Library Catalog to WordPress integrations.
 * Version: 0.1.0
 * Requires PHP: 8.4
 * Requires at least: 6.5
 * License: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Rombt\ThemeComponentLibraryBridge;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/src/Bridge.php';

add_action(
    'theme_core/composition_runtime_ready',
    static function (mixed $runtime): void {
        (new Bridge())->registerRuntime($runtime);
    },
    10,
    1,
);
