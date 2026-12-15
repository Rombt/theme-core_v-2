<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Integration;
use Rombt\ThemeCore\Integration\Contracts\InitializableIntegrationInterface;
final readonly class IntegrationInitializer
{
    /** @param iterable<InitializableIntegrationInterface> $integrations */
    public function initialize(iterable $integrations, IntegrationContext $context): void
    {
        foreach ($integrations as $integration) $integration->initialize($context);
    }
}
