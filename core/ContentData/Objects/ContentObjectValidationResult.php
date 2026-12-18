<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Objects;

use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;

final readonly class ContentObjectValidationResult
{
    /** @param list<DiagnosticEntry> $warnings */
    public function __construct(
        private ContentObjectCollection $objects,
        private array $warnings = [],
    ) {
    }

    public function objects(): ContentObjectCollection { return $this->objects; }

    /** @return list<DiagnosticEntry> */
    public function warnings(): array { return $this->warnings; }
}
