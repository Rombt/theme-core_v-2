<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Integration;

use InvalidArgumentException;
use RuntimeException;
use Rombt\ThemeCore\Integration\Contracts\IntegrationInterface;
use Rombt\ThemeCore\Platform\TargetPlatform;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations\IntegrationsConfiguration;

final readonly class IntegrationRegistry
{
    /** @var array<string, IntegrationInterface> */
    private array $integrations;

    /** @param iterable<IntegrationInterface> $integrations */
    public function __construct(iterable $integrations)
    {
        $registered = [];

        foreach ($integrations as $integration) {
            $id = $integration->id();

            if (!preg_match('/^[a-z][a-z0-9_.-]*$/', $id)) {
                throw new InvalidArgumentException('Integration ID must be a lowercase identifier.');
            }

            if (isset($registered[$id])) {
                throw new InvalidArgumentException(sprintf('Integration "%s" is already registered.', $id));
            }

            $registered[$id] = $integration;
        }

        $this->integrations = $registered;
    }

    /** @return list<IntegrationInterface> */
    public function resolve(TargetPlatform $platform): array
    {
        return array_values(array_filter(
            $this->integrations,
            static fn (IntegrationInterface $integration): bool => $integration->supports($platform),
        ));
    }

    /** @return list<IntegrationInterface> */
    public function resolveConfigured(
        TargetPlatform $platform,
        IntegrationsConfiguration $configuration,
    ): array {
        $resolved = [];

        foreach ($configuration->integrations() as $id => $settings) {
            if (!is_string($id)) {
                throw new RuntimeException('Integration IDs must be strings.');
            }

            if (!is_array($settings)) {
                throw new RuntimeException(sprintf('Integration "%s" configuration must be an array.', $id));
            }

            if (($settings['enabled'] ?? true) === false) {
                continue;
            }

            $integration = $this->integrations[$id] ?? null;
            if ($integration === null) {
                throw new RuntimeException(sprintf('Configured integration "%s" is not registered.', $id));
            }

            if (!$integration->supports($platform)) {
                throw new RuntimeException(sprintf(
                    'Integration "%s" does not support target platform "%s".',
                    $id,
                    $platform->id()->value(),
                ));
            }

            $resolved[] = $integration;
        }

        return $resolved;
    }
}
