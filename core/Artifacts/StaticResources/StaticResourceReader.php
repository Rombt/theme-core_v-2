<?php
declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\StaticResources;

use RuntimeException;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\ThemeConfiguration\ResourcePackagePathResolver;
use Rombt\ThemeCore\ThemeIR\Domains\StaticResources\StaticResource;
use Rombt\ThemeCore\ThemeIR\Domains\StaticResources\StaticResourceFile;

final readonly class StaticResourceReader
{
    private string $resourcePackage;

    public function __construct(Application $app, string $packagePath)
    {
        $configuration = $app->getContext()->get(ApplicationContextKeys::CONFIGURATION);
        $this->resourcePackage = (new ResourcePackagePathResolver())->resolve(
            $packagePath,
            $configuration->get('theme.resource_package'),
        );
    }

    public function read(StaticResource $resource, StaticResourceFile $file): string
    {
        $packageRoot = realpath($this->resourcePackage);
        $root = realpath($this->resourcePackage . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $resource->resource()));
        if ($packageRoot === false || $root === false || !is_dir($root) || !$this->isWithin($root, $packageRoot)) {
            throw new RuntimeException(sprintf('Static resource directory "%s" was not found or resolves outside the resource package.', $resource->resource()));
        }

        $path = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file->source()));
        if ($path === false || !is_file($path) || !$this->isWithin($path, $root)) {
            throw new RuntimeException(sprintf('Static resource file "%s/%s" is missing or resolves outside its resource directory.', $resource->resource(), $file->source()));
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException(sprintf('Unable to read static resource file "%s".', $path));
        }
        return $content;
    }

    private function isWithin(string $path, string $root): bool
    {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return str_starts_with(strtolower($path), strtolower($prefix));
    }
}
