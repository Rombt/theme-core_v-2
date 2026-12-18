<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings;

use Rombt\ThemeCore\ThemeConfiguration\Contracts\ConfigurationDomainInterface;

final readonly class ContentCompositionMappingsConfiguration implements ConfigurationDomainInterface
{
    /** @var array<string, array<string, array<string, list<array<string, mixed>>>>> */
    private array $mappings;

    public function __construct(array $data)
    {
        if (
            array_diff(array_keys($data), ['mappings']) !== []
            || !is_array($data['mappings'] ?? null)
        ) {
            throw new \InvalidArgumentException(
                'Content Composition Mappings require a mappings array.',
            );
        }

        $this->mappings = $data['mappings'];
    }

    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function mappings(): array
    {
        return $this->mappings;
    }

    public function find(
        string $contentPackage,
        string $contentType,
        string $composition,
    ): ?array {
        return $this->mappings[$contentPackage][$contentType][$composition] ?? null;
    }
}