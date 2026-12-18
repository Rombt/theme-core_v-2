<?php
declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources;

use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemeComponentDomainInterface;

final readonly class StaticResourcesConfiguration implements ThemeComponentDomainInterface
{
    /** @var list<StaticResource> */
    private array $resources;

    public function __construct(array $resources)
    {
        $items = [];
        foreach ($resources as $id => $definition) {
            if (!is_array($definition)) {
                throw new \InvalidArgumentException(sprintf('Static resource "%s" must be an array.', (string) $id));
            }
            $files = [];
            foreach (($definition['files'] ?? []) as $file) {
                if (!is_array($file)) {
                    throw new \InvalidArgumentException(sprintf('Every file in static resource "%s" must be an array.', (string) $id));
                }
                $files[] = new StaticResourceFile(
                    (string) ($file['source'] ?? ''),
                    (string) ($file['destination'] ?? ''),
                );
            }
            $items[] = new StaticResource(
                (string) $id,
                (string) ($definition['resource'] ?? ''),
                $files,
            );
        }
        $this->resources = $items;
    }

    /** @return list<StaticResource> */
    public function resources(): array
    {
        return $this->resources;
    }
}
