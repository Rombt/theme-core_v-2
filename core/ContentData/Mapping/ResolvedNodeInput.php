<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\ContentData\Mapping;
final readonly class ResolvedNodeInput
{
    public function __construct(
        private string $path,
        private string $nodeId,
        private string $inputId,
        private mixed $value,
        private ?string $sourceField,
    ) {}
    public function path(): string { return $this->path; }
    public function nodeId(): string { return $this->nodeId; }
    public function inputId(): string { return $this->inputId; }
    public function value(): mixed { return $this->value; }
    public function sourceField(): ?string { return $this->sourceField; }
}