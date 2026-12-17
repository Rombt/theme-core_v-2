<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

final readonly class DiscoveredContentConfigurationPackage
{
    /** @param array<string, mixed> $configuration */
    public function __construct(
        private ContentPackageId $id,
        private string $path,
        private array $configuration,
    ) {
    }

    public function id(): ContentPackageId { return $this->id; }
    public function path(): string { return $this->path; }

    /** @return array<string, mixed> */
    public function configuration(): array { return $this->configuration; }
}
