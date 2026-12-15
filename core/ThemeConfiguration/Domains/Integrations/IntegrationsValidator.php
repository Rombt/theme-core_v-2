<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations;
use RuntimeException;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainValidatorInterface;
final readonly class IntegrationsValidator implements DomainValidatorInterface
{
    public function validate(ConfigurationDomain $domain): void
    {
        $configuration = $domain->configuration();
        if (!$configuration instanceof IntegrationsConfiguration) {
            throw new RuntimeException('Integrations domain has an invalid configuration type.');
        }
        foreach ($configuration->integrations() as $id => $settings) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_.-]*$/', $id)) {
                throw new RuntimeException('Integration IDs must be lowercase identifiers.');
            }
            if (!is_array($settings)) {
                throw new RuntimeException(sprintf('Integration "%s" configuration must be an array.', $id));
            }
            if (array_key_exists('enabled', $settings) && !is_bool($settings['enabled'])) {
                throw new RuntimeException(sprintf('Integration "%s" field [enabled] must be bool.', $id));
            }
            if (array_key_exists('config', $settings) && !is_array($settings['config'])) {
                throw new RuntimeException(sprintf('Integration "%s" field [config] must be an array.', $id));
            }
        }
    }
}
