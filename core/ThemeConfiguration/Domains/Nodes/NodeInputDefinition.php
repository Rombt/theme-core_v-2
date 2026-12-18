<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes;

final readonly class NodeInputDefinition
{
    public function __construct(
        private string $id,
        private string $type,
        private bool $required = false,
        private bool $nullable = false,
        private mixed $default = null,
        private bool $hasDefault = false,
    ) {
    }

    public function id(): string { return $this->id; }
    public function type(): string { return $this->type; }
    public function required(): bool { return $this->required; }
    public function nullable(): bool { return $this->nullable; }
    public function default(): mixed { return $this->default; }
    public function hasDefault(): bool { return $this->hasDefault; }
}