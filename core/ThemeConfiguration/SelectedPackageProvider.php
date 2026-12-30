<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\ThemeConfiguration;
use Rombt\ThemeCore\Platform\RenderingArchitecture;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Configuration\ConfigurationPackageSources;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\PackageLoaderInterface;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\PackageSelectorInterface;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\SelectedPackageProviderInterface;
final readonly class SelectedPackageProvider implements SelectedPackageProviderInterface
{
    public function __construct(private ConfigurationInterface $configuration, private PackageSelectorInterface $selector, private PackageLoaderInterface $loader) {}
    private function packageId(): PackageId
    {
        return new PackageId(ConfigurationPackageSources::from($this->configuration)->themePackageId());
    }
    public function architecture(): RenderingArchitecture
    {
        $selected = $this->selector->select($this->packageId());
        return RenderingArchitecture::fromPackage($selected->registration());
    }
    public function provide(): ThemeConfigurationPackage
    {
        $selected = $this->selector->select($this->packageId());
        return $this->loadPackage($selected->registration());
    }

    public function loadPackage(\\Rombt\\ThemeCore\\ThemeConfiguration\\Contracts\\ThemePackageInterface $package): ThemeConfigurationPackage
    {
        return $this->loader->load($package);
    }
}
