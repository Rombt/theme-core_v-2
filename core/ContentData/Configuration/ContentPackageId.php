<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

use InvalidArgumentException;

final readonly class ContentPackageId
{
    public function __construct(private string $value)
    {
        if (preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\z/', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid Content Configuration Package ID "%s".', $value));
        }
    }

    public function value(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
