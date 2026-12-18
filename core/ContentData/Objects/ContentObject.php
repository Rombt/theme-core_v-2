<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Objects;

final readonly class ContentObject
{
    /**
     * @param array<string, mixed> $fields
     * @param array<string, string|list<string>|null> $relationships
     */
    public function __construct(
        private string $objectId,
        private string $contentType,
        private array $fields,
        private array $relationships,
    ) {
    }

    public function objectId(): string { return $this->objectId; }
    public function contentType(): string { return $this->contentType; }

    /** @return array<string, mixed> */
    public function fields(): array { return $this->fields; }

    /** @return array<string, string|array|null> */
    public function relationships(): array { return $this->relationships; }
}
