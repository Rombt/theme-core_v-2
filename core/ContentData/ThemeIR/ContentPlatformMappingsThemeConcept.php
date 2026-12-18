<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\ContentData\ThemeIR;
use Rombt\ThemeCore\ThemeIR\Contracts\ThemeConceptInterface;
final readonly class ContentPlatformMappingsThemeConcept implements ThemeConceptInterface
{
    /** @param array<string, string> $templateIdentifiers Object ID => platform template identifier */
    public function __construct(private array $templateIdentifiers) {}
    public function id(): string { return 'content.platform_mappings'; }
    /** @return array<string, string> */
    public function templateIdentifiers(): array { return $this->templateIdentifiers; }
    public function templateIdentifier(string $objectId): ?string { return $this->templateIdentifiers[$objectId] ?? null; }
    public function functionComponents(): array { return []; }
}
