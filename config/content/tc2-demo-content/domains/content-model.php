<?php

declare(strict_types=1);

/**
 * CMS-independent Content Model Definition.
 */

return [
    'content_types' => [
        'page' => [
            'fields' => [
                'title' => [
                    'type' => 'string',
                    'required' => true,
                ],
                'content' => [
                    'type' => 'formatted_content',
                    'required' => false,
                ],
            ],
            'relationships' => [
                'parent' => [
                    'source_type' => 'page',
                    'target_type' => 'page',
                    'cardinality' => 'many-to-one',
                    'required' => false,
                ],
            ],
        ],
    ],
];
