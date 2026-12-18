<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\ThemeIR;

use Rombt\ThemeCore\ContentData\Mapping\ContentCompositionMappingResult;
use Rombt\ThemeCore\ThemeIR\Contracts\ThemeConceptInterface;

final readonly class ContentPagesThemeConcept implements ThemeConceptInterface
{
    /** @param list<ContentCompositionMappingResult> $pages */
    public function __construct(private array $pages)
    {
    }

    public function id(): string { return 'content.pages'; }

    /** @return list<ContentCompositionMappingResult> */
    public function pages(): array { return $this->pages; }

    public function functionComponents(): array { return []; }
}
