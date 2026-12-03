<?php
declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources;

final readonly class StaticResource
{
    /** @param list<StaticResourceFile> $files */
    public function __construct(
        private string $id,
        private string $resource,
        private array $files,
    ) {}

    public function id(): string { return $this->id; }
    public function resource(): string { return $this->resource; }
    /** @return list<StaticResourceFile> */
    public function files(): array { return $this->files; }
}
