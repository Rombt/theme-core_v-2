<?php

declare(strict_types=1);

return [
    'index' => [
        'type' => 'template',
        'rendering' => 'template',
        'children' => [
            ['id' => 'page-content', 'node' => 'page-content', 'slot' => 5],
        ],
    ],
    'page-index' => [
        'type' => 'template',
        'rendering' => 'template',
        'children' => [
            ['id' => 'page-content', 'node' => 'page-content', 'slot' => 5],
        ],
    ],
    'page-about' => [
        'type' => 'template',
        'rendering' => 'template',
        'children' => [
            ['id' => 'page-content', 'node' => 'page-content', 'slot' => 5],
        ],
    ],
];
