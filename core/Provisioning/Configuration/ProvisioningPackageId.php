<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

use InvalidArgumentException;

final readonly class ProvisioningPackageId
{
    public function __construct(private string $value)
    {
        if (preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\z/', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid Provisioning Configuration Package ID "%s".', $value));
        }
    }

    public function value(): string { return $this->value; }
    public function __toString(): string { return $this->value; }
}
