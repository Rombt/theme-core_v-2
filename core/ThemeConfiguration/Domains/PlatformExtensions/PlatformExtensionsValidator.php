<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainValidatorInterface;
use RuntimeException;

final readonly class PlatformExtensionsValidator implements DomainValidatorInterface
{
    public function validate(ConfigurationDomain $domain): void
    {
        $configuration = $domain->configuration();

        if (!$configuration instanceof PlatformExtensionsConfiguration) {
            throw new RuntimeException(sprintf('Expected %s, got %s.', PlatformExtensionsConfiguration::class, $configuration::class));
        }

        foreach ($configuration->platforms() as $platformId => $extension) {
            if (!is_string($platformId) || preg_match('/\A[a-z][a-z0-9._-]*\z/', $platformId) !== 1) {
                throw new InvalidArgumentException(sprintf('Platform ID "%s" is invalid.', (string) $platformId));
            }

            if (!is_array($extension)) {
                throw new InvalidArgumentException(sprintf('Platform extension "%s" must be an array.', $platformId));
            }

            $unknownSections = array_diff(array_keys($extension), ['content_types', 'fields', 'relationships']);
            if ($unknownSections !== []) {
                throw new InvalidArgumentException(sprintf(
                    'Platform extension "%s" contains unsupported section "%s".',
                    $platformId,
                    (string) reset($unknownSections),
                ));
            }

            foreach (['content_types', 'fields', 'relationships'] as $section) {
                if (array_key_exists($section, $extension) && !is_array($extension[$section])) {
                    throw new InvalidArgumentException(sprintf('Platform extension "%s" section "%s" must be an array.', $platformId, $section));
                }
            }

            foreach (($extension['content_types'] ?? []) as $typeId => $definition) {
                $this->assertIdentifier($typeId, sprintf('Content Type in platform "%s"', $platformId));
                if (!is_array($definition)) {
                    throw new InvalidArgumentException(sprintf('Platform extension "%s" Content Type "%s" must be an array.', $platformId, $typeId));
                }
            }

            foreach (($extension['fields'] ?? []) as $typeId => $fields) {
                $this->assertIdentifier($typeId, sprintf('Content Type field group in platform "%s"', $platformId));
                if (!is_array($fields)) {
                    throw new InvalidArgumentException(sprintf('Platform extension "%s" fields for Content Type "%s" must be an array.', $platformId, $typeId));
                }

                foreach ($fields as $fieldId => $definition) {
                    $this->assertIdentifier($fieldId, sprintf('Field in platform "%s"', $platformId));
                    if (!is_array($definition)) {
                        throw new InvalidArgumentException(sprintf('Platform extension "%s" Field "%s.%s" must be an array.', $platformId, $typeId, $fieldId));
                    }
                }
            }

            foreach (($extension['relationships'] ?? []) as $relationshipId => $definition) {
                $this->assertQualifiedRelationshipIdentifier($relationshipId, sprintf('Relationship in platform "%s"', $platformId));
                if (!is_array($definition)) {
                    throw new InvalidArgumentException(sprintf('Platform extension "%s" Relationship "%s" must be an array.', $platformId, $relationshipId));
                }
            }
        }
    }

    private function assertIdentifier(string|int $identifier, string $kind): void
    {
        if (!is_string($identifier) || preg_match('/\A[a-z][a-z0-9_-]*\z/', $identifier) !== 1) {
            throw new InvalidArgumentException(sprintf('%s ID "%s" is invalid.', $kind, (string) $identifier));
        }
    }
    private function assertQualifiedRelationshipIdentifier(string|int $identifier, string $kind): void
    {
        if (!is_string($identifier) || preg_match('/\A[a-z][a-z0-9_-]*\.[a-z][a-z0-9_-]*\z/', $identifier) !== 1) {
            throw new InvalidArgumentException(sprintf('%s ID "%s" must use the qualified form content-type.relationship.', $kind, (string) $identifier));
        }
    }

}
