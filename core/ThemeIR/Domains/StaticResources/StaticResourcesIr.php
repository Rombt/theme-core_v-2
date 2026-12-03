<?php
declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeIR\Domains\StaticResources;

use Rombt\ThemeCore\ThemeIR\Contracts\ThemeConceptInterface;

final readonly class StaticResourcesIr implements ThemeConceptInterface
{
    /** @param list<StaticResource> $resources */
    public function __construct(private array $resources) {}
    public function id(): string { return 'static-resources'; }
    /** @return list<StaticResource> */
    public function resources(): array { return $this->resources; }
    public function functionComponents(): array { return []; }
}
