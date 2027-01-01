<?php

return [

    'project' => [
        'name' => 'theme-core-v2',
    ],

    'environment' => [],

    // PHPUnit package sources. Integration paths are configured here;
    // an omitted source uses the corresponding built-in fixture.
    'testing' => [
        'package_sources' => [
            'theme' => [
                // 'packages_path' => 'F:/projects/',
                'packages_path' => 'D:/Projects/config_packages',
                'package' => 'lusoria',
            ],
            'content' => [
                // 'packages_path' => 'F:/projects/lusoria/config/content',
                'packages_path' => 'D:/Projects/config_packages/lusoria/config/content',
            ],
            'provisioning' => [
                // 'packages_path' => 'F:/projects/lusoria/config/provisioning',
                'packages_path' => 'D:/Projects/config_packages/lusoria/config/provisioning',
            ],
        ],
    ],

    'paths' => [

        // 'bases' => [
        //     'wordpress' => '../local.wp',
        // ],

        'output' => [

            // 'absolute' => 'F:\web\local.wp\wp-content\themes',   // работа
            'absolute' => 'D:\web\multisite\wp-content\themes',   // дом

            // 'relative' => 'build/themes',
            // 'base' => 'wordpress',
            // 'path' => 'wp-content/themes',

        ],
    ],

    'content' => [
        // 'packages_path' => 'config/content',
        // 'packages_path' => 'F:/projects/lusoria/config/content',        // работа
        'packages_path' => 'D:/Projects/config_packages/lusoria/config/content',     // дом
    ],

    'provisioning' => [
        // 'packages_path' => 'F:/projects/lusoria/config/provisioning',       // работа
        'packages_path' => 'D:/Projects/config_packages/lusoria/config/provisioning',        // дом
    ],

    'theme' => [
        // 'packages_path' => 'config/themes',
        // 'package' => 'theme_blog_v_1',
        // 'resource_package' => 'config\themes\theme_blog_v_1\resources',
        // 'package' => 'theme_blog_v_0',
        // 'resource_package' => 'config\themes\theme_blog_v_0\resources',
        // 'package' => 'tc2-test',


        // 'packages_path' => 'F:/projects/',               // рабочий ПК
        'packages_path' => 'D:/Projects/config_packages',   // домашний ноут
        'package' => 'lusoria',
        'resource_package' => 'resources',
    ],

    // Theme output formatting tools. Paths are relative to the Theme Core project root.
    // Both formatters run together when package.php enables build.format_theme.
    'formatters' => [
        'theme' => [
            'html_beautify' => ['executable' => 'node_modules/.bin/html-beautify.cmd'],
            'phpcbf' => [
                'executable' => 'vendor/bin/phpcbf.bat',
                'standard' => 'core/Runtime/Formatters/conf/.phpcs.xml',
            ],
        ],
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
