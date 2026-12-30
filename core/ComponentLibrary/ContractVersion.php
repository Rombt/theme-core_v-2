<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class ContractVersion
{
    public const string CURRENT = '1.0';

    private function __construct(public int $major, public int $minor) {}

    public static function fromString(string $value): self
    {
        if (preg_match('/\A(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\z/', $value, $matches) !== 1) {
            throw new InvalidArgumentException('Contract version must use Major.Minor format.');
        }
        return new self((int) $matches[1], (int) $matches[2]);
    }

    public function value(): string { return $this->major . '.' . $this->minor; }
    public function isSupported(): bool { return $this->major === 1 && $this->minor === 0; }
}
