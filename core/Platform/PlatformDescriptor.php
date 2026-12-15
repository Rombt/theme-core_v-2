<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform;
final readonly class PlatformDescriptor
{
    /** @param list<PlatformCapability> $capabilities */
    public function __construct(private PlatformId $id, private string $version, private array $capabilities = [])
    {
        if ($version === '') throw new \InvalidArgumentException('Platform version must not be empty.');
    }
    public function id(): PlatformId { return $this->id; }
    public function version(): string { return $this->version; }
    /** @return list<PlatformCapability> */
    public function capabilities(): array { return $this->capabilities; }
    public function supports(string $capability): bool
    {
        foreach ($this->capabilities as $item) if ($item->id() === $capability) return true;
        return false;
    }
}
