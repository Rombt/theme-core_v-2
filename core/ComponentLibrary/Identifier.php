<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class Identifier
{
    private function __construct(public string $value) {}

    public static function fromString(string $value): self
    {
        if (preg_match('/\A[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*\z/', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid component library identifier "%s".', $value));
        }
        return new self($value);
    }
}
