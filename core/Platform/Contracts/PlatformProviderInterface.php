<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform\Contracts;
use Rombt\ThemeCore\Platform\PlatformDescriptor;
use Rombt\ThemeCore\Platform\TargetPlatform;
interface PlatformProviderInterface
{
    public function descriptor(): PlatformDescriptor;
    public function supports(TargetPlatform $target): bool;
    public function artifactGeneratorFactory(): PlatformArtifactGeneratorFactoryInterface;
}
