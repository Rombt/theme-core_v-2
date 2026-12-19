<?php

declare(strict_types=1);

/**
 * Map CMS-independent page fields to the Page Content Node Inputs.
 */

return [
    'mappings' => [
        'tc2-demo-content' => [
            'page' => [
                'page-index' => [
                    [
                        'source' => 'title',
                        'target' => [
                            'path' => ['page-content'],
                            'input' => 'title',
                        ],
                    ],
                    [
                        'source' => 'content',
                        'target' => [
                            'path' => ['page-content'],
                            'input' => 'content',
                        ],
                    ],
                ],
                'page-about' => [
                    [
                        'source' => 'title',
                        'target' => [
                            'path' => ['page-content'],
                            'input' => 'title',
                        ],
                    ],
                    [
                        'source' => 'content',
                        'target' => [
                            'path' => ['page-content'],
                            'input' => 'content',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
