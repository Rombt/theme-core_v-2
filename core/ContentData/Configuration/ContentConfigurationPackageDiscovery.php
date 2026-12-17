<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

use Rombt\ThemeCore\ContentData\Configuration\Contracts\ContentConfigurationPackageDiscoveryInterface;
use RuntimeException;

final readonly class ContentConfigurationPackageDiscovery implements ContentConfigurationPackageDiscoveryInterface
{
    public function discover(string $packagesPath): iterable
    {
        if (!is_dir($packagesPath)) {
            throw new RuntimeException(sprintf('Content Configuration Packages directory "%s" not found.', $packagesPath));
        }

        $ids = [];
        foreach (scandir($packagesPath) ?: [] as $directory) {
            if ($directory === '.' || $directory === '..') {
                continue;
            }

            $packagePath = $packagesPath . DIRECTORY_SEPARATOR . $directory;
            if (!is_dir($packagePath)) {
                continue;
            }

            $file = $packagePath . DIRECTORY_SEPARATOR . 'package.php';
            if (!is_file($file)) {
                continue;
            }

            $configuration = require $file;
            if (!is_array($configuration)) {
                throw new RuntimeException(sprintf('Content package file "%s" must return an array.', $file));
            }

            $id = $configuration['id'] ?? $directory;
            if (!is_string($id)) {
                throw new RuntimeException(sprintf('Content package ID in "%s" must be a string.', $file));
            }

            $packageId = new ContentPackageId($id);
            if (isset($ids[$packageId->value()])) {
                throw new RuntimeException(sprintf('Duplicate Content Configuration Package ID "%s".', $packageId->value()));
            }
            $ids[$packageId->value()] = true;

            yield new DiscoveredContentConfigurationPackage($packageId, $packagePath, $configuration);
        }
    }
}
