<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class BlockDescriptor
{
    /**
     * @param Identifier $categoryId
     * @param list<ResourceReference> $resources
     */
    private function __construct(
        public Identifier $id,
        public string $name,
        public ?string $description,
        public ReadinessStatus $status,
        public Identifier $categoryId,
        public ?Identifier $node,
        public ?Identifier $composition,
        public array $resources,
        public ?PortableBlockDescriptor $portableDefinition = null,
    ) {}

    public function withPortableDefinition(PortableBlockDescriptor $definition): self
    {
        if ($definition->id->value !== $this->id->value) {
            throw new InvalidArgumentException(sprintf(
                'Portable Block ID "%s" does not match catalog Block ID "%s".',
                $definition->id->value,
                $this->id->value,
            ));
        }

        return new self(
            $this->id,
            $this->name,
            $this->description,
            $this->status,
            $this->categoryId,
            $this->node,
            $this->composition,
            $this->resources,
            $definition,
        );
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        self::assertKeys($data, ['id', 'name', 'description', 'status', 'category_id', 'node', 'composition', 'resources']);
        $categoryValue = self::requiredString($data, 'category_id');
        $categoryId = Identifier::fromString($categoryValue);

        $node = self::optionalIdentifier($data, 'node');
        $composition = self::optionalIdentifier($data, 'composition');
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
            $categoryId,
            $node,
            $composition,
            $resources,
            null,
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
