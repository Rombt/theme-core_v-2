<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

use Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;

final readonly class ContentConfigurationPackage
{
    /** @param array<string, mixed> $configuration
     *  @param list<DiagnosticEntry> $contentObjectDiagnostics
     */
    public function __construct(
        private ContentPackageId $id,
        private string $path,
        private array $configuration,
        private DomainCollection $domains,
        private ?ContentObjectCollection $contentObjects = null,
        private array $contentObjectDiagnostics = [],
    ) {
    }

    public function id(): ContentPackageId { return $this->id; }
    public function path(): string { return $this->path; }

    /** @return array<string, mixed> */
    public function configuration(): array { return $this->configuration; }

    public function domains(): DomainCollection { return $this->domains; }

    public function contentObjects(): ContentObjectCollection
    {
        return $this->contentObjects ?? new ContentObjectCollection();
    }

    /** @return list<DiagnosticEntry> */
    public function contentObjectDiagnostics(): array
    {
        return $this->contentObjectDiagnostics;
    }
}
