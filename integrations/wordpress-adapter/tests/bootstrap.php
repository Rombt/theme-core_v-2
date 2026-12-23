<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 3);
$composerAutoloader = $projectRoot . '/vendor/autoload.php';

if (!is_file($composerAutoloader)) {
    throw new RuntimeException(
        'Composer dependencies are missing. Run composer install from the Theme Core v2 project root.'
    );
}

require_once $composerAutoloader;

$polyfillsPath = $projectRoot . '/vendor/yoast/phpunit-polyfills';

if (!defined('WP_TESTS_PHPUNIT_POLYFILLS_PATH')) {
    define('WP_TESTS_PHPUNIT_POLYFILLS_PATH', $polyfillsPath);
}

$wordpressTestsDirectory = getenv('WP_TESTS_DIR');

if (
    !is_string($wordpressTestsDirectory)
    || !is_file($wordpressTestsDirectory . '/includes/bootstrap.php')
) {
    throw new RuntimeException(
        'Set WP_TESTS_DIR to the WordPress core tests directory before running adapter integration tests.'
    );
}

require_once $wordpressTestsDirectory . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/templix-development-content-sync.php';

\Templix\WordPressSync\DevelopmentContentSync::register();
