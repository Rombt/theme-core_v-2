<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\ContentData\Mapping;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;
final readonly class ContentCompositionMappingResult
{
    /** @param list<ResolvedNodeInput> $inputs @param list<DiagnosticEntry> $errors */
    public function __construct(private string $objectId, private string $contentType, private string $compositionId, private array $inputs, private array $errors) {}
    public function objectId(): string { return $this->objectId; }
    public function contentType(): string { return $this->contentType; }
    public function compositionId(): string { return $this->compositionId; }
    public function inputs(): array { return $this->inputs; }
    public function errors(): array { return $this->errors; }
    public function isValid(): bool { return $this->errors === []; }
}