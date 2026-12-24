<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

/**
 * Built-in WordPress post statuses supported for provisioned Pages.
 *
 * This intentionally excludes workflow/internal statuses such as trash,
 * auto-draft and inherit. Custom statuses require an explicit contract change.
 */
enum WordPressPageStatus: string
{
    case Publish = 'publish';
    case Future = 'future';
    case Draft = 'draft';
    case Pending = 'pending';
    case Private = 'private';
}
