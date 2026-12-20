<?php

declare(strict_types=1);

/**
 * Target page declarations. Content values and titles remain in the
 * referenced Content Configuration Package.
 */
return [
    'front_page' => 'home',
    'pages' => [
        'home' => [
            'content_object' => 'home',
            'slug' => 'home',
            'status' => 'published',
        ],
        'about' => [
            'content_object' => 'about',
            'slug' => 'about',
            'status' => 'published',
        ],
    ],
];
