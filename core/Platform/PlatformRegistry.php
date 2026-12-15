<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform;
use InvalidArgumentException;
use RuntimeException;
use Rombt\ThemeCore\Platform\Contracts\PlatformProviderInterface;
final readonly class PlatformRegistry
{
    /** @var array<string, PlatformProviderInterface> */
    private array $providers;
    /** @param iterable<PlatformProviderInterface> $providers */
    public function __construct(iterable $providers)
    {
        $registered = [];
        foreach ($providers as $provider) {
            $id = $provider->descriptor()->id()->value();
            if (isset($registered[$id])) throw new InvalidArgumentException(sprintf('Platform "%s" is already registered.', $id));
            $registered[$id] = $provider;
        }
        $this->providers = $registered;
    }
    public function resolve(TargetPlatform $target): PlatformProviderInterface
    {
        $provider = $this->providers[$target->id()->value()] ?? null;
        if ($provider === null || !$provider->supports($target)) {
            throw new RuntimeException(sprintf('Target platform "%s" with version constraint "%s" is not supported.', $target->id()->value(), $target->versionConstraint()));
        }
        return $provider;
    }
}
