<?php

declare(strict_types=1);

/** Theme Core v2 configuration package entry point. */

return [
    'name' => 'tc2-test',
    'description' => 'Classic Basic starter theme built with Theme Core v2.',
    'version' => '1.0.0',
    'author' => 'Temforge',
    'text_domain' => 'tc2-test',
    'demo_import' => [
        'provisioning_package' => 'tc2-initial-site',
        'name' => 'TC2 Test Demo',
        'menu' => [
            'name' => 'Primary Navigation',
            'location' => 'header_nav',
            'items' => ['home', 'about'],
        ],
    ],
    'build' => [
        'strict' => false,
        'target_platform' => ['id' => 'wordpress', 'version' => '*'],
        'architectures' => ['classic'],
    ],
    'domains' => [
        'nodes' => 'nodes.php',
        'compositions' => 'compositions.php',
        'design-systems' => 'design-system.php',
        'assets' => 'assets.php',
        'integrations' => 'integrations.php',
        'functions' => 'functions.php',
        'page-composition-assignments' => 'page-composition-assignments.php',
        'content-composition-mappings' => 'content-composition-mappings.php',
    ],
];
