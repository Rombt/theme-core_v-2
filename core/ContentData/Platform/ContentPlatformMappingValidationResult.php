<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\ContentData\Platform;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;
final readonly class ContentPlatformMappingValidationResult
{
    /** @param list<DiagnosticEntry> $errors */
    public function __construct(private array $errors = []) {}
    /** @return list<DiagnosticEntry> */
    public function errors(): array { return $this->errors; }
    public function isValid(): bool { return $this->errors === []; }
}
