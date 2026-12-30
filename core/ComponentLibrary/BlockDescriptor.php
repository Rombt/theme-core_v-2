<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class BlockDescriptor
{
    /**
     * @param list<Identifier> $categoryIds
     * @param list<ResourceReference> $resources
     */
    private function __construct(
        public Identifier $id,
        public string $name,
        public ?string $description,
        public ReadinessStatus $status,
        public array $categoryIds,
        public ?Identifier $node,
        public ?Identifier $composition,
        public array $resources,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        self::assertKeys($data, ['id', 'name', 'description', 'status', 'category_ids', 'node', 'composition', 'resources']);
        $categoryValues = $data['category_ids'] ?? null;
        if (!is_array($categoryValues) || !array_is_list($categoryValues) || $categoryValues === []) {
            throw new InvalidArgumentException('Block "category_ids" must be a non-empty list.');
        }

        $categoryIds = [];
        $seenCategories = [];
        foreach ($categoryValues as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException('Block category references must be strings.');
            }
            $id = Identifier::fromString($value);
            if (isset($seenCategories[$id->value])) {
                throw new InvalidArgumentException(sprintf('Duplicate category reference "%s" on Block.', $id->value));
            }
            $seenCategories[$id->value] = true;
            $categoryIds[] = $id;
        }

        $node = self::optionalIdentifier($data, 'node');
        $composition = self::optionalIdentifier($data, 'composition');
        if ($node === null && $composition === null) {
            throw new InvalidArgumentException('Block must reference a node or composition.');
        }

        $resources = [];
        $resourceValues = $data['resources'] ?? [];
        if (!is_array($resourceValues) || !array_is_list($resourceValues)) {
            throw new InvalidArgumentException('Block "resources" must be a list.');
        }
        foreach ($resourceValues as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException('Block resource references must be strings.');
            }
            $resources[] = ResourceReference::fromString($value);
        }

        return new self(
            Identifier::fromString(self::requiredString($data, 'id')),
            self::requiredString($data, 'name'),
            self::optionalString($data, 'description'),
            self::status($data),
            $categoryIds,
            $node,
            $composition,
            $resources,
        );
    }

    /** @param array<string, mixed> $data @param list<string> $allowed */
    private static function assertKeys(array $data, array $allowed): void
    {
        $unknown = array_diff(array_keys($data), $allowed);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown block fields: ' . implode(', ', $unknown) . '.');
        }
    }

    /** @param array<string, mixed> $data */
    private static function requiredString(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Block "%s" must be a non-empty string.', $key));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function optionalString(array $data, string $key): ?string
    {
        if (!array_key_exists($key, $data)) {
            return null;
        }
        if (!is_string($data[$key])) {
            throw new InvalidArgumentException(sprintf('Block "%s" must be a string.', $key));
        }
        return $data[$key];
    }

    /** @param array<string, mixed> $data */
    private static function optionalIdentifier(array $data, string $key): ?Identifier
    {
        $value = self::optionalString($data, $key);
        return $value === null ? null : Identifier::fromString($value);
    }

    /** @param array<string, mixed> $data */
    private static function status(array $data): ReadinessStatus
    {
        $value = self::requiredString($data, 'status');
        return ReadinessStatus::tryFrom($value)
            ?? throw new InvalidArgumentException(sprintf('Unknown readiness status "%s".', $value));
    }
}
