<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

use RuntimeException;

final readonly class PreviewReadOnlyGuard
{
    public function run(callable $callback): mixed
    {
        add_filter('query', [$this, 'guardQuery'], PHP_INT_MIN);

        try {
            return $callback();
        } finally {
            remove_filter('query', [$this, 'guardQuery'], PHP_INT_MIN);
        }
    }

    public function guardQuery(string $query): string
    {
        $statement = preg_replace('~^\s*(?:(?:/\*.*?\*/|--[^\r\n]*|#[^\r\n]*)\s*)+~s', '', $query) ?? $query;
        if (preg_match(
            '~^\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME)\b~i',
            $statement,
        ) === 1) {
            throw new RuntimeException('Preview execution attempted a database write. The operation was blocked.');
        }

        return $query;
    }
}
