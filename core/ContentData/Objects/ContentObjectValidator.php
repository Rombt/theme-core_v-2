<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Objects;

use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Throwable;

final readonly class ContentObjectValidator
{
    private const array OBJECT_KEYS = ['object_id', 'content_type', 'fields', 'relationships'];

    public function __construct(
        private FieldTypeRegistry $fieldTypes,
        private FormattedContentResourceResolver $resources = new FormattedContentResourceResolver(),
    ) {
    }

    /**
     * @param array<string, mixed> $records
     */
    public function validate(
        array $records,
        ContentModelConfiguration $model,
        string $resourceRoot,
        bool $strict,
    ): ContentObjectValidationResult {
        $errors = [];
        $warnings = [];
        $objects = [];
        $seenIds = [];
        $definitions = $model->contentTypes();

        foreach ($records as $recordKey => $record) {
            $objectId = is_array($record) && is_string($record['object_id'] ?? null)
                ? $record['object_id']
                : (string) $recordKey;
            $contentType = is_array($record) && is_string($record['content_type'] ?? null)
                ? $record['content_type']
                : 'unknown';
            $context = sprintf('Content Object "%s" (Content Type "%s")', $objectId, $contentType);
            $objectErrors = [];

            if (!is_array($record)) {
                $errors[] = $context . ' must be an array.';
                continue;
            }

            foreach (self::OBJECT_KEYS as $requiredKey) {
                if (!array_key_exists($requiredKey, $record)) {
                    $objectErrors[] = sprintf('%s is missing required key "%s".', $context, $requiredKey);
                }
            }

            $unknownKeys = array_diff(array_keys($record), self::OBJECT_KEYS);
            foreach ($unknownKeys as $key) {
                $objectErrors[] = sprintf('%s contains unsupported key "%s".', $context, (string) $key);
            }

            if (preg_match('/\A[a-z][a-z0-9_-]*\z/', $objectId) !== 1) {
                $objectErrors[] = sprintf('%s has an invalid object_id.', $context);
            }

            if (preg_match('/\A[a-z][a-z0-9_-]*\z/', $objectId) === 1) {
                if (isset($seenIds[$objectId])) {
                    $objectErrors[] = sprintf('Duplicate Content Object ID "%s".', $objectId);
                } else {
                    $seenIds[$objectId] = true;
                }
            }

            if (!isset($definitions[$contentType])) {
                $objectErrors[] = sprintf('%s references an unknown Content Type.', $context);
                $errors = [...$errors, ...$objectErrors];
                continue;
            }

            $typeDefinition = $definitions[$contentType];
            $fieldDefinitions = $typeDefinition['fields'] ?? [];
            $relationshipDefinitions = $typeDefinition['relationships'] ?? [];
            if (!is_array($fieldDefinitions)) {
                $objectErrors[] = sprintf('%s has an invalid Content Type field definition map.', $context);
                $fieldDefinitions = [];
            }
            if (!is_array($relationshipDefinitions)) {
                $objectErrors[] = sprintf('%s has an invalid Content Type Relationship definition map.', $context);
                $relationshipDefinitions = [];
            }

            $fields = $record['fields'] ?? [];
            $relationships = $record['relationships'] ?? [];

            if (!is_array($fields)) {
                $objectErrors[] = sprintf('%s field "fields" must be an array.', $context);
                $fields = [];
            }

            if (!is_array($relationships)) {
                $objectErrors[] = sprintf('%s field "relationships" must be an array.', $context);
                $relationships = [];
            }

            foreach (array_diff(array_keys($fields), array_keys($fieldDefinitions)) as $fieldId) {
                $objectErrors[] = sprintf('%s contains unknown field "%s".', $context, (string) $fieldId);
            }

            $normalizedFields = [];
            foreach ($fieldDefinitions as $fieldId => $definition) {
                if (!is_string($fieldId) || !is_array($definition)) {
                    $objectErrors[] = sprintf('%s contains an invalid Field Definition.', $context);
                    continue;
                }

                if (!array_key_exists($fieldId, $fields)) {
                    if (($definition['required'] ?? false) === true) {
                        $objectErrors[] = sprintf('%s is missing required field "%s".', $context, $fieldId);
                    }
                    continue;
                }

                $fieldTypeId = $definition['type'] ?? null;
                if (!is_string($fieldTypeId)) {
                    $objectErrors[] = sprintf('%s field "%s" has an invalid Field Type definition.', $context, $fieldId);
                    continue;
                }

                try {
                    $fieldType = $this->fieldTypes->get($fieldTypeId);
                    $value = $fieldType->normalize($fields[$fieldId]);
                    $fieldType->validate($value);
                    $normalizedFields[$fieldId] = $value;

                    if ($fieldTypeId === 'formatted_content' && is_string($value)) {
                        try {
                            $resolved = $this->resources->resolve($resourceRoot, $value);
                            if ($resolved === null) {
                                $message = sprintf('%s field "%s" references a missing or unreadable HTML resource "%s".', $context, $fieldId, $value);
                                if ($strict) {
                                    $objectErrors[] = $message;
                                } else {
                                    $warnings[] = new DiagnosticEntry(
                                        DiagnosticLevel::WARNING,
                                        $message,
                                        new DiagnosticContext([
                                            'object_id' => $objectId,
                                            'content_type' => $contentType,
                                            'field' => $fieldId,
                                        ]),
                                        ['path' => $value],
                                        new \DateTimeImmutable(),
                                    );
                                }
                            }
                        } catch (Throwable $exception) {
                            $objectErrors[] = sprintf('%s field "%s": %s', $context, $fieldId, $exception->getMessage());
                        }
                    }
                } catch (Throwable $exception) {
                    $objectErrors[] = sprintf('%s field "%s": %s', $context, $fieldId, $exception->getMessage());
                }
            }

            foreach (array_diff(array_keys($relationships), array_keys($relationshipDefinitions)) as $relationshipId) {
                $objectErrors[] = sprintf('%s contains unknown Relationship "%s".', $context, (string) $relationshipId);
            }

            $normalizedRelationships = [];
            foreach ($relationshipDefinitions as $relationshipId => $definition) {
                if (!is_string($relationshipId) || !is_array($definition)) {
                    $objectErrors[] = sprintf('%s contains an invalid Relationship Definition.', $context);
                    continue;
                }

                $required = $definition['required'] ?? false;
                if (!is_bool($required)) {
                    $objectErrors[] = sprintf('%s Relationship "%s" has an invalid required definition.', $context, $relationshipId);
                    continue;
                }

                $cardinality = $definition['cardinality'] ?? null;
                if (!is_string($cardinality) || !in_array($cardinality, ['one-to-one', 'one-to-many', 'many-to-one', 'many-to-many'], true)) {
                    $objectErrors[] = sprintf('%s Relationship "%s" has an invalid cardinality definition.', $context, $relationshipId);
                    continue;
                }
                $collection = in_array($cardinality, ['one-to-many', 'many-to-many'], true);
                $present = array_key_exists($relationshipId, $relationships);

                if (!$present) {
                    if ($required) {
                        $objectErrors[] = sprintf('%s is missing required Relationship "%s".', $context, $relationshipId);
                    }
                    continue;
                }

                $value = $relationships[$relationshipId];
                if (!$collection && $value === null && !$required) {
                    $normalizedRelationships[$relationshipId] = null;
                    continue;
                }

                if ($collection) {
                    if (!is_array($value) || !array_is_list($value)) {
                        $objectErrors[] = sprintf('%s Relationship "%s" must be a list of object_id strings.', $context, $relationshipId);
                        continue;
                    }
                    if ($required && $value === []) {
                        $objectErrors[] = sprintf('%s required Relationship "%s" must not be empty.', $context, $relationshipId);
                    }
                    $references = $value;
                } else {
                    if (!is_string($value) || $value === '') {
                        $objectErrors[] = sprintf('%s Relationship "%s" must contain one object_id string.', $context, $relationshipId);
                        continue;
                    }
                    $references = [$value];
                }

                $validReferences = [];
                foreach ($references as $reference) {
                    if (!is_string($reference) || preg_match('/\A[a-z][a-z0-9_-]*\z/', $reference) !== 1) {
                        $objectErrors[] = sprintf('%s Relationship "%s" contains an invalid object_id.', $context, $relationshipId);
                        continue;
                    }
                    $validReferences[] = $reference;
                }

                $normalizedRelationships[$relationshipId] = $collection ? $validReferences : ($validReferences[0] ?? null);
            }

            if ($objectErrors !== []) {
                $errors = [...$errors, ...$objectErrors];
            }

            if (preg_match('/\A[a-z][a-z0-9_-]*\z/', $objectId) === 1 && !isset($objects[$objectId])) {
                $objects[$objectId] = new ContentObject($objectId, $contentType, $normalizedFields, $normalizedRelationships);
            }
        }

        foreach ($objects as $object) {
            $typeDefinition = $definitions[$object->contentType()] ?? [];
            $relationshipDefinitions = $typeDefinition['relationships'] ?? [];
            if (!is_array($relationshipDefinitions)) {
                continue;
            }

            foreach ($relationshipDefinitions as $relationshipId => $definition) {
                if (!is_string($relationshipId) || !is_array($definition)) {
                    continue;
                }
                $targetType = $definition['target_type'] ?? null;
                if (!is_string($targetType)) {
                    continue;
                }
                $value = $object->relationships()[$relationshipId] ?? null;
                $references = is_array($value) ? $value : (is_string($value) ? [$value] : []);

                foreach ($references as $reference) {
                    if (!isset($objects[$reference])) {
                        $errors[] = sprintf(
                            'Content Object "%s" (Content Type "%s") Relationship "%s" references missing Content Object "%s".',
                            $object->objectId(),
                            $object->contentType(),
                            $relationshipId,
                            $reference,
                        );
                        continue;
                    }

                    if ($objects[$reference]->contentType() !== $targetType) {
                        $errors[] = sprintf(
                            'Content Object "%s" (Content Type "%s") Relationship "%s" targets "%s" with Content Type "%s"; expected "%s".',
                            $object->objectId(),
                            $object->contentType(),
                            $relationshipId,
                            $reference,
                            $objects[$reference]->contentType(),
                            $targetType,
                        );
                    }
                }
            }
        }

        $this->validatePageParentAcyclicity($objects, $definitions, $errors);

        if ($errors !== []) {
            throw new ContentObjectValidationException($errors);
        }

        return new ContentObjectValidationResult(new ContentObjectCollection($objects), $warnings);
    }

    /**
     * @param array<string, ContentObject> $objects
     * @param array<string, array<string, mixed>> $definitions
     * @param list<string> $errors
     */
    private function validatePageParentAcyclicity(array $objects, array $definitions, array &$errors): void
    {
        $pageRelationships = $definitions['page']['relationships'] ?? null;
        if (!is_array($pageRelationships) || !isset($pageRelationships['parent'])) {
            return;
        }

        $reported = [];

        foreach ($objects as $objectId => $object) {
            if ($object->contentType() !== 'page') {
                continue;
            }

            $visited = [];
            $path = [];
            $current = $objectId;

            while (true) {
                if (isset($visited[$current])) {
                    $cycle = array_slice($path, $visited[$current]);
                    sort($cycle);
                    $key = implode('->', $cycle);

                    if (!isset($reported[$key])) {
                        $errors[] = sprintf(
                            'Page parent Relationship contains a cycle among Content Objects: %s.',
                            $key,
                        );
                        $reported[$key] = true;
                    }
                    break;
                }

                $visited[$current] = count($path);
                $path[] = $current;

                $parent = $objects[$current]->relationships()['parent'] ?? null;
                if (
                    !is_string($parent)
                    || !isset($objects[$parent])
                    || $objects[$parent]->contentType() !== 'page'
                ) {
                    break;
                }

                $current = $parent;
            }
        }
    }
}
