<?php
declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeComponents\Domains\StaticResources;

use Rombt\ThemeCore\ThemeComponents\Contracts\ThemeComponentInterface;

final readonly class StaticResourcesComponent implements ThemeComponentInterface
{
    /** @param list<StaticResource> $resources */
    public function __construct(private array $resources) {}
    /** @return list<StaticResource> */
    public function resources(): array { return $this->resources; }
}
