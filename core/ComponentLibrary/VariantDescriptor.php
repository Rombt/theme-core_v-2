<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class VariantDescriptor
{
    private function __construct(
        public Identifier $id,
        public Identifier $blockId,
        public string $name,
        public ?string $description,
        public ?ReadinessStatus $status,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $unknown = array_diff(array_keys($data), ['id', 'block_id', 'name', 'description', 'status']);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown variant fields: ' . implode(', ', $unknown) . '.');
        }

        $status = null;
        if (array_key_exists('status', $data)) {
            $value = $data['status'];
            if (!is_string($value) || ($status = ReadinessStatus::tryFrom($value)) === null) {
                throw new InvalidArgumentException(sprintf('Unknown readiness status "%s".', is_scalar($value) ? (string) $value : get_debug_type($value)));
            }
        }

        return new self(
            Identifier::fromString(self::requiredString($data, 'id')),
            Identifier::fromString(self::requiredString($data, 'block_id')),
            self::requiredString($data, 'name'),
            self::optionalString($data, 'description'),
            $status,
        );
    }

    /** @param array<string, mixed> $data */
    private static function requiredString(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Variant "%s" must be a non-empty string.', $key));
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
            throw new InvalidArgumentException(sprintf('Variant "%s" must be a string.', $key));
        }
        return $data[$key];
    }
}
