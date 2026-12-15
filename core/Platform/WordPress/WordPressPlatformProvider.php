<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform\WordPress;
use Rombt\ThemeCore\Platform\Contracts\PlatformArtifactGeneratorFactoryInterface;
use Rombt\ThemeCore\Platform\Contracts\PlatformProviderInterface;
use Rombt\ThemeCore\Platform\PlatformCapability;
use Rombt\ThemeCore\Platform\PlatformDescriptor;
use Rombt\ThemeCore\Platform\PlatformId;
use Rombt\ThemeCore\Platform\TargetPlatform;
final class WordPressPlatformProvider implements PlatformProviderInterface
{
    private PlatformDescriptor $descriptor;
    public function __construct(string $version = '6.x')
    {
        $this->descriptor = new PlatformDescriptor(new PlatformId('wordpress'), $version, [
            new PlatformCapability('rendering.classic'),
            new PlatformCapability('rendering.block'),
            new PlatformCapability('assets.registration'),
            new PlatformCapability('functions.php'),
        ]);
    }
    public function descriptor(): PlatformDescriptor { return $this->descriptor; }
    public function supports(TargetPlatform $target): bool
    {
        return $target->id()->value() === 'wordpress'
            && in_array($target->versionConstraint(), ['*', '6.x', '^6.0'], true);
    }
    public function artifactGeneratorFactory(): PlatformArtifactGeneratorFactoryInterface
    {
        return new WordPressArtifactGeneratorFactory();
    }
}
