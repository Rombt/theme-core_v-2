<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

use RuntimeException;

final readonly class ProvisioningConfigurationPackageDiscovery
{
    /** @return iterable<DiscoveredProvisioningConfigurationPackage> */
    public function discover(string $packagesPath): iterable
    {
        if (!is_dir($packagesPath)) {
            throw new RuntimeException(sprintf('Provisioning Configuration Packages directory "%s" not found.', $packagesPath));
        }

        $ids = [];
        foreach (scandir($packagesPath) ?: [] as $directory) {
            if ($directory === '.' || $directory === '..') {
                continue;
            }

            $packagePath = $packagesPath . DIRECTORY_SEPARATOR . $directory;
            $file = $packagePath . DIRECTORY_SEPARATOR . 'package.php';
            if (!is_dir($packagePath) || !is_file($file)) {
                continue;
            }

            $configuration = require $file;
            if (!is_array($configuration)) {
                throw new RuntimeException(sprintf('Provisioning package file "%s" must return an array.', $file));
            }

            $id = $configuration['id'] ?? $directory;
            if (!is_string($id)) {
                throw new RuntimeException(sprintf('Provisioning package ID in "%s" must be a string.', $file));
            }

            $packageId = new ProvisioningPackageId($id);
            if (isset($ids[$packageId->value()])) {
                throw new RuntimeException(sprintf('Duplicate Provisioning Configuration Package ID "%s".', $packageId->value()));
            }
            $ids[$packageId->value()] = true;

            yield new DiscoveredProvisioningConfigurationPackage($packageId, $packagePath, $configuration);
        }
    }
}
