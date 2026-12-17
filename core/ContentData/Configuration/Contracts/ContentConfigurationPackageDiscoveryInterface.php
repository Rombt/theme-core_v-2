<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration\Contracts;

use Rombt\ThemeCore\ContentData\Configuration\DiscoveredContentConfigurationPackage;

interface ContentConfigurationPackageDiscoveryInterface
{
    /** @return iterable<DiscoveredContentConfigurationPackage> */
    public function discover(string $packagesPath): iterable;
}
