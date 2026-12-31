<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

use RuntimeException;

final readonly class PreviewReadOnlyGuard
{
    public function run(callable $callback): mixed
    {
        add_filter('query', [$this, 'guardQuery'], PHP_INT_MAX);

        try {
            return $callback();
        } finally {
            remove_filter('query', [$this, 'guardQuery'], PHP_INT_MIN);
        }
    }

    public function guardQuery(string $query): string
    {
        $statement = preg_replace('~^\s*(?:(?:/\*.*?\*/|--[^\r\n]*|#[^\r\n]*)\s*)+~s', '', $query) ?? $query;
        $startsWithMutation = preg_match(
            '~^\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME|CALL|EXEC|EXECUTE|LOAD|SET|LOCK|UNLOCK|GRANT|REVOKE|ANALYZE|OPTIMIZE|REPAIR|FLUSH|BEGIN|START|COMMIT|ROLLBACK)\b~i',
            $statement,
        ) === 1;
        $writeCte = preg_match('~^\s*WITH\b~i', $statement) === 1
            && preg_match('~\b(?:INSERT\s+INTO|UPDATE\s+\S+\s+SET|DELETE\s+FROM|REPLACE\s+INTO)\b~i', $statement) === 1;
        $fileWrite = preg_match('~\bINTO\s+(?:OUTFILE|DUMPFILE)\b~i', $statement) === 1;

        if ($startsWithMutation || $writeCte || $fileWrite) {
            throw new RuntimeException('Preview execution attempted a database write. The operation was blocked.');
        }

        return $query;
    }
}
