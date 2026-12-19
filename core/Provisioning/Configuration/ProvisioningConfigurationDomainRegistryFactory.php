<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistration;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistry;

final readonly class ProvisioningConfigurationDomainRegistryFactory
{
    public function create(): DomainRegistry
    {
        return new DomainRegistry([
            'provisioning-definitions' => new DomainRegistration(
                new DomainId('provisioning-definitions'),
                ProvisioningDefinitionsConfiguration::class,
                new ProvisioningDefinitionsValidator(),
            ),
        ]);
    }
}
