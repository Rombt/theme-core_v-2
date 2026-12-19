<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution;

final readonly class ProvisioningPageOperation
{
    public function __construct(
        public string $platformId,
        public string $provisioningPackageId,
        public string $provisioningPageId,
        public string $contentObjectId,
        public string $slug,
        public string $status,
        public string $title,
        public string $content,
        public ?string $parentNativeId,
    ) {
    }

    public function identity(): string
    {
        return $this->provisioningPackageId . ':' . $this->provisioningPageId;
    }
}
