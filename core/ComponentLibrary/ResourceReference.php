<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class ResourceReference
{
    private function __construct(public string $value) {}

    public static function fromString(string $value): self
    {
        if ($value === '' || str_contains($value, '\\')) {
            throw new InvalidArgumentException('Resource reference must be a non-empty slash-separated relative identifier.');
        }

        foreach (explode('/', $value) as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
                || preg_match('/\\A[a-zA-Z0-9][a-zA-Z0-9._-]*\\z/', $segment) !== 1
            ) {
                throw new InvalidArgumentException(sprintf('Invalid resource reference "%s".', $value));
            }
        }

        return new self($value);
    }
}
