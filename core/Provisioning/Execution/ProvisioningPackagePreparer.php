<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution;

use Rombt\\ThemeCore\\ContentData\\Configuration\\ContentConfigurationPackageLoader;
use Rombt\\ThemeCore\\ContentData\\Configuration\\DiscoveredContentConfigurationPackage;
use Rombt\\ThemeCore\\Provisioning\\Configuration\\DiscoveredProvisioningConfigurationPackage;
use Rombt\\ThemeCore\\Provisioning\\Configuration\\ProvisioningConfigurationPackageLoader;

final readonly class ProvisioningPackagePreparer
{
    public function __construct(
        private ContentConfigurationPackageLoader $contentLoader,
        private ProvisioningConfigurationPackageLoader $provisioningLoader,
    ) {
    }

    public function prepare(
        DiscoveredContentConfigurationPackage $contentPackage,
        DiscoveredProvisioningConfigurationPackage $provisioningPackage,
        bool $strict = true,
    ): PreparedProvisioning {
        $content = $this->contentLoader->load($contentPackage, $strict);
        $provisioning = $this->provisioningLoader->load($provisioningPackage, $content);

        return new PreparedProvisioning($content, $provisioning);
    }
}
