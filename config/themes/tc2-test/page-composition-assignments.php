<?php

declare(strict_types=1);

/**
 * Assign Demo Content pages to the theme's existing index Composition.
 *
 * The same Composition is deliberately reused for both page objects.
 */

return [
    'content_package' => 'tc2-demo-content',
    'assignments' => [
        'home' => [
            'composition' => 'page-index',
        ],
        'about' => [
            'composition' => 'page-index',
        ],
    ],
];
