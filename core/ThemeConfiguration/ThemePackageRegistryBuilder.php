<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration;

use RuntimeException;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageRegistryBuilderInterface;

final class ThemePackageRegistryBuilder implements ThemePackageRegistryBuilderInterface
{
    /** @param iterable<DiscoveredPackage> $packages */
    public function build(iterable $packages): ThemePackageRegistry
    {
        $registrations = [];
        foreach ($packages as $package) {
            $registration = new ThemePackageRegistration($package);
            $id = $registration->id()->value();
            if (isset($registrations[$id])) {
                throw new RuntimeException(sprintf('Duplicate global Theme package ID "%s".', $id));
            }
            $registrations[$id] = $registration;
        }
        return new ThemePackageRegistry($registrations);
    }
}
