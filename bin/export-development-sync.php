<?php

declare(strict_types=1);

/**
 * Export the current Development Content Synchronization declaration as JSON.
 *
 * Usage:
 * php bin/export-development-sync.php --project-id=lusoria --blog-id=1
 */

$options = getopt('', ['project-id:', 'blog-id:']);
$projectId = $options['project-id'] ?? null;
$blogId = filter_var($options['blog-id'] ?? null, FILTER_VALIDATE_INT);

if (!is_string($projectId) || trim($projectId) === '') {
    fwrite(STDERR, "Missing required option --project-id.\n");
    exit(2);
}
if (!is_int($blogId) || $blogId < 1) {
    fwrite(STDERR, "Missing or invalid required option --blog-id (positive integer).\n");
    exit(2);
}

putenv('THEME_CORE_OPERATION=development-sync-export');
putenv('THEME_CORE_SYNC_PROJECT_ID=' . $projectId);
putenv('THEME_CORE_SYNC_BLOG_ID=' . $blogId);

try {
    require dirname(__DIR__) . '/core/Bootstrap/application.php';
} catch (Throwable $exception) {
    fwrite(STDERR, 'Development Sync export failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
