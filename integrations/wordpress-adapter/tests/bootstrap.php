<?php

declare(strict_types=1);

$wordpressTestsDirectory = getenv('WP_TESTS_DIR');
if (!is_string($wordpressTestsDirectory) || !is_file($wordpressTestsDirectory . '/includes/bootstrap.php')) {
    throw new RuntimeException('Set WP_TESTS_DIR to the WordPress core tests directory before running adapter integration tests.');
}

require_once $wordpressTestsDirectory . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/templix-development-content-sync.php';

\Templix\WordPressSync\DevelopmentContentSync::register();
