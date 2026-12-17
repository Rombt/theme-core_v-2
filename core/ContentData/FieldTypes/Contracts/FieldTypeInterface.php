<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\FieldTypes\Contracts;

/**
 * Defines the universal behavior of a content field value type.
 *
 * Implementations must not depend on a target CMS.
 */
interface FieldTypeInterface
{
    public function id(): string;

    /**
     * Converts an input value to the canonical value representation.
     *
     * @throws \InvalidArgumentException When the value cannot be normalized.
     */
    public function normalize(mixed $value): mixed;

    /**
     * Validates a value in its canonical representation.
     *
     * @throws \InvalidArgumentException When the value is invalid.
     */
    public function validate(mixed $value): void;

    /**
     * Validates constraints declared by an individual Field Definition.
     *
     * Implementations must reject unsupported or incompatible constraints.
     *
     * @param array<string, mixed> $constraints
     * @throws \InvalidArgumentException When constraints are invalid.
     */
    public function validateConstraints(array $constraints): void;
}
