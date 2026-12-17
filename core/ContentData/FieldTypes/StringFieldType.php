<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\FieldTypes;

use InvalidArgumentException;
use Rombt\ThemeCore\ContentData\FieldTypes\Contracts\FieldTypeInterface;

final readonly class StringFieldType implements FieldTypeInterface
{
    public function id(): string
    {
        return 'string';
    }

    public function normalize(mixed $value): mixed
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('Field value of type "string" must be a string.');
        }

        return $value;
    }

    public function validate(mixed $value): void
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('String field value must not be empty or whitespace-only.');
        }
    }

    public function validateConstraints(array $constraints): void
    {
        if ($constraints !== []) {
            throw new InvalidArgumentException('Field Type "string" does not support constraints.');
        }
    }
}
