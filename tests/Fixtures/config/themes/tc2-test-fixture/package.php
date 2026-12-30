<?php

declare(strict_types=1);

/**
 * Minimal Theme Configuration Package used by Theme Core's isolated tests.
 * Keep this fixture independent from Temforge-generated frontend assets.
 */

return [
    'name' => 'tc2-test-fixture',
    'description' => 'Minimal Theme Core isolated test fixture.',
    'version' => '1.0.0',
    'build' => [
        'strict' => false,
        'target_platform' => ['id' => 'wordpress', 'version' => '*'],
        'architectures' => ['classic'],
    ],
    'domains' => [],
];
