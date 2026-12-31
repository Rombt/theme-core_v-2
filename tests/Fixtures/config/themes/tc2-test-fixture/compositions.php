<?php

declare(strict_types=1);

return [
    'index' => [
        'type' => 'template',
        'rendering' => 'template',
        'children' => [
            ['id' => 'page-content', 'node' => 'page-content'],
        ],
    ],
    'page-index' => [
        'type' => 'template',
        'rendering' => 'template',
        'children' => [
            ['id' => 'page-content', 'node' => 'page-content'],
        ],
    ],
    'page-about' => [
        'type' => 'template',
        'rendering' => 'template',
        'children' => [
            ['id' => 'page-content', 'node' => 'page-content'],
        ],
    ],
];
