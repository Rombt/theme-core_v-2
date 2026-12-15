<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;
final readonly class TargetPlatform
{
    public function __construct(private PlatformId $id, private string $versionConstraint = '*')
    {
        if ($versionConstraint === '') {
            throw new \InvalidArgumentException('Target platform version constraint must not be empty.');
        }
    }
    public static function fromPackage(ThemePackageInterface $package): self
    {
        $build = $package->configuration()['build'] ?? [];
        $target = is_array($build) ? ($build['target_platform'] ?? null) : null;
        if ($target === null) return new self(new PlatformId('wordpress'));
        if (!is_array($target)) {
            throw new \RuntimeException('Theme package field [build.target_platform] must be an array.');
        }
        $id = $target['id'] ?? null;
        $version = $target['version'] ?? '*';
        if (!is_string($id) || !is_string($version)) {
            throw new \RuntimeException('Target platform requires string fields [id] and [version].');
        }
        return new self(new PlatformId($id), $version);
    }
    public function id(): PlatformId { return $this->id; }
    public function versionConstraint(): string { return $this->versionConstraint; }
}
