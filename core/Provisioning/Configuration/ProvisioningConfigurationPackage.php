<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

use Rombt\ThemeCore\ContentData\Configuration\ContentPackageId;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use LogicException;

final readonly class ProvisioningConfigurationPackage
{
    /** @param array<string, mixed> $configuration */
    public function __construct(
        private ProvisioningPackageId $id,
        private ContentPackageId $contentPackageId,
        private string $path,
        private array $configuration,
        private DomainCollection $domains,
    ) {
    }

    public function id(): ProvisioningPackageId { return $this->id; }
    public function contentPackageId(): ContentPackageId { return $this->contentPackageId; }
    public function path(): string { return $this->path; }

    /** @return array<string, mixed> */
    public function configuration(): array { return $this->configuration; }

    public function domains(): DomainCollection { return $this->domains; }

    public function definitions(): ProvisioningDefinitionsConfiguration
    {
        $configuration = $this->domains->get(new DomainId('provisioning-definitions'))->configuration();
        if (!$configuration instanceof ProvisioningDefinitionsConfiguration) {
            throw new LogicException('Provisioning Definitions domain has an invalid configuration type.');
        }

        return $configuration;
    }
}
