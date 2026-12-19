<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

final readonly class DiscoveredProvisioningConfigurationPackage
{
    /** @param array<string, mixed> $configuration */
    public function __construct(
        private ProvisioningPackageId $id,
        private string $path,
        private array $configuration,
    ) {
    }

    public function id(): ProvisioningPackageId { return $this->id; }
    public function path(): string { return $this->path; }

    /** @return array<string, mixed> */
    public function configuration(): array { return $this->configuration; }
}
