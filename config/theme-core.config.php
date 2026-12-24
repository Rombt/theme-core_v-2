<?php

return [

    'project' => [
        'name' => 'theme-core-v2',
    ],

    'environment' => [],

    // PHPUnit-only package sources. Override individual paths for integration runs.
    'testing' => [
        'package_sources' => [
            'theme' => [
                'packages_path' => getenv('THEME_CORE_TEST_THEME_PACKAGES_PATH') ?: null,
                'package' => getenv('THEME_CORE_TEST_THEME_PACKAGE') ?: null,
            ],
            'content' => [
                'packages_path' => getenv('THEME_CORE_TEST_CONTENT_PACKAGES_PATH') ?: null,
            ],
            'provisioning' => [
                'packages_path' => getenv('THEME_CORE_TEST_PROVISIONING_PACKAGES_PATH') ?: null,
            ],
        ],
    ],

    'paths' => [

        // 'bases' => [
        //     'wordpress' => '../local.wp',
        // ],

        'output' => [

            'absolute' => 'F:\web\local.wp\wp-content\themes',   // работа
            // 'absolute' => 'D:\web\multisite\wp-content\themes',   // дом

            // 'relative' => 'build/themes',
            // 'base' => 'wordpress',
            // 'path' => 'wp-content/themes',

        ],
    ],

    'content' => [
        // 'packages_path' => 'config/content',
        'packages_path' => 'F:/projects/lusoria/config/content',        // работа
        // 'packages_path' => 'D:/Projects/config_packages/lusoria/config/content',     // дом
    ],

    'provisioning' => [
        'packages_path' => 'F:/projects/lusoria/config/provisioning',       // работа
        // 'packages_path' => 'D:/Projects/config_packages/lusoria/config/provisioning',        // дом
    ],

    'theme' => [
        // 'packages_path' => 'config/themes',
        // 'package' => 'theme_blog_v_1',
        // 'resource_package' => 'config\themes\theme_blog_v_1\resources',
        // 'package' => 'theme_blog_v_0',
        // 'resource_package' => 'config\themes\theme_blog_v_0\resources',
        // 'package' => 'tc2-test',


        'packages_path' => 'F:/projects/',               // рабочий ПК
        // 'packages_path' => 'D:/Projects/config_packages',   // домашний ноут
        'package' => 'lusoria',
        'resource_package' => 'resources',
    ],

    'php_parser' => [
        // 'format' => 'pretty_print',
        'format' => 'format_preserving',
    ],

    'logging' => [
        'enabled' => true,

        'runtime_path' => 'logs/runtime.log',
        'runtime_append' => true,

        'debug_path' => 'logs/debug.log',
        'debug_append' => false,
    ],

    'diagnostic' => [
        'enabled' => true,
        'path' => 'logs/diagnostic.log',
    ],

];
