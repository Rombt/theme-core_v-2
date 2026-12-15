<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
final readonly class PlatformBuildContext
{
    public function __construct(
        private Application $application,
        private string $packagePath,
        private ConfigurationInterface $configuration,
    ) {}
    public function application(): Application { return $this->application; }
    public function packagePath(): string { return $this->packagePath; }
    public function configuration(): ConfigurationInterface { return $this->configuration; }
}
