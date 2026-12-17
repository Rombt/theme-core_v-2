<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;

final readonly class ContentConfigurationPackage
{
    /** @param array<string, mixed> $configuration */
    public function __construct(
        private ContentPackageId $id,
        private string $path,
        private array $configuration,
        private DomainCollection $domains,
    ) {
    }

    public function id(): ContentPackageId { return $this->id; }
    public function path(): string { return $this->path; }

    /** @return array<string, mixed> */
    public function configuration(): array { return $this->configuration; }

    public function domains(): DomainCollection { return $this->domains; }
}
