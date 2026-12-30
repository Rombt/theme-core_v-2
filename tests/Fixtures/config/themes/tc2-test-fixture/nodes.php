<?php

declare(strict_types=1);

return [
    'page-content' => [
        'type' => 'content',
        'name' => 'Page Content',
        'inputs' => [
            'title' => ['type' => 'string', 'required' => true],
            'content' => ['type' => 'formatted_content', 'required' => false],
        ],
    ],
];
