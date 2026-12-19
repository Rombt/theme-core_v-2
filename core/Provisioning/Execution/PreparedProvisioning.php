<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution;

use Rombt\\ThemeCore\\ContentData\\Configuration\\ContentConfigurationPackage;
use Rombt\\ThemeCore\\Provisioning\\Configuration\\ProvisioningConfigurationPackage;

final readonly class PreparedProvisioning
{
    public function __construct(
        private ContentConfigurationPackage $contentPackage,
        private ProvisioningConfigurationPackage $provisioningPackage,
    ) {
        if ($contentPackage->id()->value() !== $provisioningPackage->contentPackageId()->value()) {
            throw new \\InvalidArgumentException('Prepared Provisioning packages reference different Content Configuration Packages.');
        }
    }

    public function contentPackage(): ContentConfigurationPackage
    {
        return $this->contentPackage;
    }

    public function provisioningPackage(): ProvisioningConfigurationPackage
    {
        return $this->provisioningPackage;
    }
}
