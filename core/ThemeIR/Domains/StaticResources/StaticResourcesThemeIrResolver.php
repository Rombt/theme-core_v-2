<?php
declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeIR\Domains\StaticResources;

use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\Domains\StaticResources\StaticResourcesComponent;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;
use Rombt\ThemeCore\ThemeIR\Contracts\ThemeIrResolverInterface;

final readonly class StaticResourcesThemeIrResolver implements ThemeIrResolverInterface
{
    public function resolve(ThemeComponentCollection $components): StaticResourcesIr
    {
        $wrapper = $components->find(new ComponentId('static-resources'));
        if ($wrapper === null) {
            return new StaticResourcesIr([]);
        }
        $component = $wrapper->component();
        if (!$component instanceof StaticResourcesComponent) {
            throw new \LogicException('Invalid "static-resources" theme component.');
        }
        $resources = [];
        foreach ($component->resources() as $resource) {
            $files = [];
            foreach ($resource->files() as $file) {
                $files[] = new StaticResourceFile($file->source(), $file->destination());
            }
            $resources[] = new StaticResource($resource->id(), $resource->resource(), $files);
        }
        return new StaticResourcesIr($resources);
    }
}
