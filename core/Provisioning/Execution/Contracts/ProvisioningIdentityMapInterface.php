<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution\\Contracts;

interface ProvisioningIdentityMapInterface
{
    public function find(
        string $platformId,
        string $provisioningPackageId,
        string $provisioningPageId,
    ): ?string;

    public function store(
        string $platformId,
        string $provisioningPackageId,
        string $provisioningPageId,
        string $nativeId,
    ): void;
}
