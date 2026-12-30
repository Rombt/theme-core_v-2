<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

enum ReadinessStatus: string
{
    case EXPERIMENTAL = 'experimental';
    case IN_PROGRESS = 'in_progress';
    case READY = 'ready';
    case DEPRECATED = 'deprecated';
}
