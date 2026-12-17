<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\FieldTypes;

use InvalidArgumentException;
use RuntimeException;
use Rombt\ThemeCore\ContentData\FieldTypes\Contracts\FieldTypeInterface;

final readonly class FieldTypeRegistry
{
    /** @var array<string, FieldTypeInterface> */
    private array $types;

    /** @param iterable<FieldTypeInterface> $types */
    public function __construct(iterable $types = [])
    {
        $registered = [];

        foreach ($types as $type) {
            $id = $type->id();

            if (preg_match('/\A[a-z][a-z0-9._-]*\z/', $id) !== 1) {
                throw new InvalidArgumentException(sprintf('Invalid Field Type ID "%s".', $id));
            }

            if (isset($registered[$id])) {
                throw new InvalidArgumentException(sprintf('Field Type "%s" is already registered.', $id));
            }

            $registered[$id] = $type;
        }

        $this->types = $registered;
    }

    public static function withBuiltIns(): self
    {
        return new self([
            new StringFieldType(),
            new FormattedContentFieldType(),
        ]);
    }

    public function has(string $id): bool
    {
        return isset($this->types[$id]);
    }

    public function get(string $id): FieldTypeInterface
    {
        return $this->types[$id] ?? throw new RuntimeException(
            sprintf('Field Type "%s" is not registered.', $id),
        );
    }

    /** @return array<string, FieldTypeInterface> */
    public function all(): array
    {
        return $this->types;
    }
}
