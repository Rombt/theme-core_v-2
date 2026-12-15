<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform;
use InvalidArgumentException;
final readonly class PlatformId
{
    public function __construct(private string $value)
    {
        if (!preg_match('/^[a-z][a-z0-9-]*$/', $value)) {
            throw new InvalidArgumentException('Platform ID must be a lowercase identifier.');
        }
    }
    public function value(): string { return $this->value; }
}
