<?php
declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources;

final readonly class StaticResourceFile
{
    public function __construct(
        private string $source,
        private string $destination,
    ) {}

    public function source(): string { return $this->source; }
    public function destination(): string { return $this->destination; }
}
