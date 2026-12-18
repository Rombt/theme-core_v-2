<?php

declare(strict_types=1);

return [
    'site-logo' => [
        'type' => 'common',
        'rendering' => 'inline',
        'resource' => 'site_logo_01',
        'name' => 'Site Logo',
    ],
    'primary-navigation' => [
        'type' => 'navigation',
        'rendering' => 'inline',
        'resource' => 'primary_navigation_01',
        'name' => 'Primary Navigation',
    ],
    'page-content' => [
        'type' => 'content',
        'name' => 'Page Content',
        'inputs' => [
            'title' => [
                'type' => 'string',
                'required' => true,
            ],
            'content' => [
                'type' => 'formatted_content',
                'required' => false,
            ],
        ],
    ],
];
