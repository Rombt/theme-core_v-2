<?php

declare(strict_types=1);

if (!defined('THEME_CORE_TESTING')) {
    define('THEME_CORE_TESTING', true);
}

if (!defined('THEME_CORE_TEST_MODE')) {
    $mode = getenv('THEME_CORE_TEST_MODE') ?: 'isolated';
    define('THEME_CORE_TEST_MODE', strtolower(trim($mode)));
}

require dirname(__DIR__) . '/vendor/autoload.php';
