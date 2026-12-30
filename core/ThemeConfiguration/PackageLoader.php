<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryLoader;
use Rombt\ThemeCore\Platform\RenderingArchitecture;
use Rombt\ThemeCore\Platform\TargetPlatform;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainRegistryInterface;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\PackageLoaderInterface;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;

final class PackageLoader implements PackageLoaderInterface
{
    public function __construct(
        private readonly DomainRegistryInterface $domains,
        private readonly ComponentLibraryLoader $componentLibraries = new ComponentLibraryLoader(),
    ) {
    }

    public function load(ThemePackageInterface $package): ThemeConfigurationPackage
    {
        $configuration = $package->configuration();
        $build = $configuration['build'] ?? [];
        if (!is_array($build)) {
            throw new \RuntimeException('Theme package field [build] must be an array.');
        }
        if (array_key_exists('strict', $build) && !is_bool($build['strict'])) {
            throw new \RuntimeException('Theme package field [build.strict] must be bool.');
        }
        if (array_key_exists('format_theme', $build) && !is_bool($build['format_theme'])) {
            throw new \RuntimeException('Theme package field [build.format_theme] must be bool.');
        }

        TargetPlatform::fromPackage($package);
        RenderingArchitecture::fromPackage($package);

        $domains = new DomainCollection($this->loadDomains($package->path(), $configuration['domains'] ?? []));
        $libraries = $this->componentLibraries->load($package, $domains);

        return new ThemeConfigurationPackage(
            package: $package,
            domains: $domains,
            componentLibraries: $libraries,
        );
    }

    /** @param array<string, string> $domains
     *  @return iterable<ConfigurationDomain>
     */
    private function loadDomains(string $packagePath, array $domains): iterable
    {
        foreach ($domains as $id => $file) {
            yield $this->loadDomain($id, $packagePath . '/' . $file);
        }
    }

    private function loadDomain(string $id, string $file): ConfigurationDomain
    {
        $registration = $this->domains->get(new DomainId($id));
        $data = require $file;
        if (!is_array($data)) {
            throw new \RuntimeException(sprintf('Domain "%s" must return array.', $id));
        }
        $domain = new ConfigurationDomain(
            id: $registration->id(),
            configuration: new ($registration->domainClass())($data),
        );
        $registration->validator()->validate($domain);
        return $domain;
    }
}
