<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 4);
$composerAutoloader = $projectRoot . '/vendor/autoload.php';

if (!is_file($composerAutoloader)) {
    throw new RuntimeException('Composer dependencies are missing. Run composer install from the Theme Core v2 repository root.');
}

require_once $composerAutoloader;

$wordpressTestsDirectory = getenv('WP_TESTS_DIR');
if (!is_string($wordpressTestsDirectory) || !is_file($wordpressTestsDirectory . '/includes/bootstrap.php')) {
    throw new RuntimeException('Set WP_TESTS_DIR to the WordPress core test suite directory before running runtime host tests.');
}

require_once $wordpressTestsDirectory . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/component-library-bridge/component-library-bridge.php';
require_once dirname(__DIR__) . '/src/RuntimePublisher.php';
