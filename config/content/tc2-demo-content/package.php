<?php

declare(strict_types=1);

/**
 * Content Configuration Package entry point.
 *
 * This package provides CMS-independent page definitions and sample content.
 */

return [
    'id' => 'tc2-demo-content',
    'format_version' => 1,
    'domains' => [
        'content-model' => 'domains/content-model.php',
        'platform-extensions' => 'domains/platform-extensions.php',
    ],
];
