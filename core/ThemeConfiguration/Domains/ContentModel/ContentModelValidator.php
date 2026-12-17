<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel;

use InvalidArgumentException;
use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainValidatorInterface;
use RuntimeException;

final readonly class ContentModelValidator implements DomainValidatorInterface
{
    private const array CARDINALITIES = [
        'one-to-one',
        'one-to-many',
        'many-to-one',
        'many-to-many',
    ];

    public function __construct(private FieldTypeRegistry $fieldTypes)
    {
    }

    public function validate(ConfigurationDomain $domain): void
    {
        $configuration = $domain->configuration();

        if (!$configuration instanceof ContentModelConfiguration) {
            throw new RuntimeException(sprintf(
                'Expected %s, got %s.',
                ContentModelConfiguration::class,
                $configuration::class,
            ));
        }

        $contentTypes = $configuration->contentTypes();

        foreach ($contentTypes as $typeId => $type) {
            $this->assertIdentifier($typeId, 'Content Type');

            if (!is_array($type)) {
                throw new InvalidArgumentException(sprintf('Content Type "%s" must be an array.', $typeId));
            }

            $this->assertAllowedKeys($type, ['fields', 'relationships'], sprintf('Content Type "%s"', $typeId));

            $fields = $type['fields'] ?? [];
            if (!is_array($fields)) {
                throw new InvalidArgumentException(sprintf('Fields of Content Type "%s" must be an array.', $typeId));
            }

            foreach ($fields as $fieldId => $field) {
                $this->assertIdentifier($fieldId, sprintf('Field in Content Type "%s"', $typeId));

                if (!is_array($field)) {
                    throw new InvalidArgumentException(sprintf('Field "%s.%s" must be an array.', $typeId, $fieldId));
                }

                $this->assertAllowedKeys($field, ['type', 'required', 'constraints'], sprintf('Field "%s.%s"', $typeId, $fieldId));

                $fieldType = $field['type'] ?? null;
                if (!is_string($fieldType) || $fieldType === '') {
                    throw new InvalidArgumentException(sprintf('Field "%s.%s" must declare a non-empty type.', $typeId, $fieldId));
                }

                $typeImplementation = $this->fieldTypes->get($fieldType);

                if (array_key_exists('required', $field) && !is_bool($field['required'])) {
                    throw new InvalidArgumentException(sprintf('Field "%s.%s" required must be bool.', $typeId, $fieldId));
                }

                $constraints = $field['constraints'] ?? [];
                if (!is_array($constraints)) {
                    throw new InvalidArgumentException(sprintf('Field "%s.%s" constraints must be an array.', $typeId, $fieldId));
                }

                $typeImplementation->validateConstraints($constraints);
            }

            $relationships = $type['relationships'] ?? [];
            if (!is_array($relationships)) {
                throw new InvalidArgumentException(sprintf('Relationships of Content Type "%s" must be an array.', $typeId));
            }

            foreach ($relationships as $relationshipId => $relationship) {
                $this->assertIdentifier($relationshipId, sprintf('Relationship in Content Type "%s"', $typeId));

                if (!is_array($relationship)) {
                    throw new InvalidArgumentException(sprintf('Relationship "%s.%s" must be an array.', $typeId, $relationshipId));
                }

                $this->assertAllowedKeys(
                    $relationship,
                    ['source_type', 'target_type', 'cardinality', 'required'],
                    sprintf('Relationship "%s.%s"', $typeId, $relationshipId),
                );

                $source = $relationship['source_type'] ?? null;
                $target = $relationship['target_type'] ?? null;
                $cardinality = $relationship['cardinality'] ?? null;
                $required = $relationship['required'] ?? false;

                if ($source !== $typeId) {
                    throw new InvalidArgumentException(sprintf('Relationship "%s.%s" source_type must match its owning Content Type.', $typeId, $relationshipId));
                }

                if (!is_string($target) || !isset($contentTypes[$target])) {
                    throw new InvalidArgumentException(sprintf('Relationship "%s.%s" references an unknown target Content Type.', $typeId, $relationshipId));
                }

                if (!is_string($cardinality) || !in_array($cardinality, self::CARDINALITIES, true)) {
                    throw new InvalidArgumentException(sprintf('Relationship "%s.%s" has an unsupported cardinality.', $typeId, $relationshipId));
                }

                if (!is_bool($required)) {
                    throw new InvalidArgumentException(sprintf('Relationship "%s.%s" required must be bool.', $typeId, $relationshipId));
                }
            }
        }
    }

    /** @param array<string, mixed> $definition
     *  @param list<string> $allowed
     */
    private function assertAllowedKeys(array $definition, array $allowed, string $context): void
    {
        $unknown = array_diff(array_keys($definition), $allowed);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('%s contains unsupported key "%s".', $context, (string) reset($unknown)));
        }
    }

    private function assertIdentifier(string|int $identifier, string $kind): void
    {
        if (!is_string($identifier) || preg_match('/\A[a-z][a-z0-9_-]*\z/', $identifier) !== 1) {
            throw new InvalidArgumentException(sprintf('%s ID "%s" is invalid.', $kind, (string) $identifier));
        }
    }
}
