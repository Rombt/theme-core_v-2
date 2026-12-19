<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution\\Contracts;

use Rombt\\ThemeCore\\Provisioning\\Execution\\ProvisioningPageOperation;

interface ProvisioningPageExecutorInterface
{
    public function platformId(): string;

    /**
     * Create or update the CMS page represented by the operation.
     *
     * When nativeId is null, the executor must reconcile an existing object
     * by the stable provisioning identity before creating a new object.
     *
     * @return non-empty-string Native CMS object identifier.
     */
    public function upsert(ProvisioningPageOperation $operation, ?string $nativeId): string;
}
