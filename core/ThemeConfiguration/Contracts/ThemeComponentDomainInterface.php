<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Contracts;

/**
 * Marks configuration domains whose definitions produce Theme Components.
 *
 * Other configuration domains remain part of the Theme Package but are
 * processed by their own pipeline stages and are not passed to component
 * builders.
 */
interface ThemeComponentDomainInterface extends ConfigurationDomainInterface
{
}
