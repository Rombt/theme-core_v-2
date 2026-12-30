<?php

declare(strict_types=1);

/**
 * Minimal Theme Configuration Package used by Theme Core's isolated tests.
 * It retains the Nodes and Compositions domains required by the full lifecycle
 * while intentionally excluding file-backed resources and generated assets.
 */

return [
    'name' => 'tc2-test',
    'description' => 'Minimal Theme Core isolated test fixture.',
    'version' => '1.0.0',
    'build' => [
        'strict' => false,
        'target_platform' => ['id' => 'wordpress', 'version' => '*'],
        'architectures' => ['classic'],
    ],
    'domains' => [
        'nodes' => 'nodes.php',
        'compositions' => 'compositions.php',
    ],
];
