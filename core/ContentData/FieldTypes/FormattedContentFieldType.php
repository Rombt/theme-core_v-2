<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\FieldTypes;

use InvalidArgumentException;
use Rombt\ThemeCore\ContentData\FieldTypes\Contracts\FieldTypeInterface;

final readonly class FormattedContentFieldType implements FieldTypeInterface
{
    public function id(): string
    {
        return 'formatted_content';
    }

    public function normalize(mixed $value): mixed
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('Field value of type "formatted_content" must be a resource path string.');
        }

        return $value;
    }

    public function validate(mixed $value): void
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('Formatted content resource path must not be empty.');
        }

        if (
            str_contains($value, "\\")
            || str_contains($value, "\0")
            || str_starts_with($value, '/')
            || preg_match('/\A[A-Za-z]:/', $value) === 1
        ) {
            throw new InvalidArgumentException('Formatted content resource path must be a relative POSIX path.');
        }

        $segments = explode('/', $value);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('Formatted content resource path contains an invalid path segment.');
            }
        }

        if (strtolower(pathinfo($value, PATHINFO_EXTENSION)) !== 'html') {
            throw new InvalidArgumentException('Formatted content resource path must reference an HTML file.');
        }
    }

    public function validateConstraints(array $constraints): void
    {
        if ($constraints !== []) {
            throw new InvalidArgumentException('Field Type "formatted_content" does not support constraints.');
        }
    }
}
