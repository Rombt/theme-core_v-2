<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations;

use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemeComponentDomainInterface;

final readonly class IntegrationsConfiguration implements ThemeComponentDomainInterface
{
    /** @param array<array-key, mixed> $integrations */
    public function __construct(private array $integrations)
    {
    }

    /** @return array<array-key, mixed> */
    public function integrations(): array
    {
        return $this->integrations;
    }

    /** @return array<array-key, mixed> */
    public function toArray(): array
    {
        return $this->integrations;
    }
}
