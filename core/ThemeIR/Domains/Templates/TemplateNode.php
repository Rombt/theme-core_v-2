<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeIR\Domains\Templates;

use Rombt\ThemeCore\ThemeIR\FunctionDefinition;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateNodeType;

final readonly class TemplateNode
{
    /**
     * @param list<TemplateNode> $children
     * @param list<string> $instancePath
     */
    public function __construct(
        private string $id,
        private ?string $nodeId,
        private ?string $compositionId,
        private TemplateNodeType $type,
        private ?Resource $resource,
        private ?FunctionDefinition $function,
        private ?Rendering $rendering,
        private ?int $slot,
        private array $children = [],
        private bool $resourceSkipped = false,
        private ?string $destination = null,
        private array $instancePath = [],
        private bool $hasInstanceOverrides = false,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function nodeId(): ?string
    {
        return $this->nodeId;
    }

    public function compositionId(): ?string
    {
        return $this->compositionId;
    }

    public function type(): TemplateNodeType
    {
        return $this->type;
    }

    public function resource(): ?Resource
    {
        return $this->resource;
    }

    public function function(): ?FunctionDefinition
    {
        return $this->function;
    }

    public function rendering(): ?Rendering
    {
        return $this->rendering;
    }

    public function slot(): ?int
    {
        return $this->slot;
    }

    public function resourceSkipped(): bool
    {
        return $this->resourceSkipped;
    }

    public function destination(): ?string
    {
        return $this->destination;
    }

    /** @return list<string> */
    public function instancePath(): array
    {
        return $this->instancePath;
    }

    public function hasInstanceOverrides(): bool
    {
        return $this->hasInstanceOverrides;
    }

    /**
     * @return list<TemplateNode>
     */
    public function children(): array
    {
        return $this->children;
    }
}
