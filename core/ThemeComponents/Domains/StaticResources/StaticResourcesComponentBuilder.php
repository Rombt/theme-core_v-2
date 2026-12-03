<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeComponents\Domains\StaticResources;

use LogicException;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\Contracts\ThemeComponentBuilderInterface;
use Rombt\ThemeCore\ThemeComponents\ThemeComponent;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources\StaticResourcesConfiguration;

final readonly class StaticResourcesComponentBuilder implements ThemeComponentBuilderInterface
{
    public function supports(ConfigurationDomain $domain): bool
    {
        return $domain->configuration() instanceof StaticResourcesConfiguration;
    }

    public function build(ConfigurationDomain $domain): ThemeComponent
    {
        $configuration = $domain->configuration();

        if (!$configuration instanceof StaticResourcesConfiguration) {
            throw new LogicException('Invalid Static Resources configuration.');
        }

        $resources = [];

        foreach ($configuration->resources() as $resource) {
            $files = [];

            foreach ($resource->files() as $file) {
                $files[] = new StaticResourceFile(
                    $file->source(),
                    $file->destination(),
                );
            }

            $resources[] = new StaticResource(
                $resource->id(),
                $resource->resource(),
                $files,
            );
        }

        return new ThemeComponent(
            new ComponentId('static-resources'),
            new StaticResourcesComponent($resources),
        );
    }
}
