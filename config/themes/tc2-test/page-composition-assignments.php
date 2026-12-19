<?php

declare(strict_types=1);

/**
 * Assign each Demo Content page to its dedicated page Composition.
 */

return [
    'content_package' => 'tc2-demo-content',
    'assignments' => [
        'home' => [
            'composition' => 'page-index',
        ],
        'about' => [
            'composition' => 'page-about',
        ],
    ],
];
