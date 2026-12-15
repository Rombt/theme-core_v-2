<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform;
use InvalidArgumentException;
final readonly class PlatformCapability
{
    public function __construct(private string $id)
    {
        if (!preg_match('/^[a-z][a-z0-9_.-]*$/', $id)) {
            throw new InvalidArgumentException('Capability ID must be a lowercase identifier.');
        }
    }
    public function id(): string { return $this->id; }
}
