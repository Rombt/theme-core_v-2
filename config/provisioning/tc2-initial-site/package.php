<?php

declare(strict_types=1);

/**
 * Provisioning Configuration Package for the tc2 sample site.
 *
 * This package declares target page state only. It does not execute
 * operations against WordPress or any other CMS.
 */
return [
    'id' => 'tc2-initial-site',
    'format_version' => 1,
    'content_package' => 'tc2-demo-content',
    'domains' => [
        'provisioning-definitions' => 'domains/provisioning-definitions.php',
    ],
];
