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
            remove_filter('query', [$this, 'guardQuery'], PHP_INT_MAX);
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

        if (
            ($startsWithMutation || $writeCte || $fileWrite)
            && !$this->isAllowedGlobalStylesTransientWrite($statement)
        ) {
            $this->logBlockedQueryCaller($statement);

            throw new RuntimeException('Preview execution attempted a database write. The operation was blocked.');
        }

        return $query;
    }

    /**
     * WordPress lazily persists this internal cache while rendering dynamic blocks.
     *
     * Keep the exception limited to the two option names used by the transient API;
     * all other database mutations remain blocked.
     */
    private function isAllowedGlobalStylesTransientWrite(string $statement): bool
    {
        $transientNames = [
            '_transient_wp_styles_for_blocks',
            '_transient_timeout_wp_styles_for_blocks',
        ];
        foreach ($transientNames as $name) {
            $quotedName = preg_quote($name, '~');

            $isOptionUpdate = preg_match(
                '~^\\s*UPDATE\\s+[`"]?[a-zA-Z0-9_$]*options[`"]?\\s+SET\\b.*\\bWHERE\\b.*\\boption_name\\s*=\\s*[\'"]'
                . $quotedName
                . '[\'"]\\s*;?\\s*$~is',
                $statement,
            ) === 1;

            $isOptionInsert = preg_match(
                '~^\\s*INSERT\\s+INTO\\s+[`"]?[a-zA-Z0-9_$]*options[`"]?\\s*'
                . '\\(\\s*[`"]?option_name[`"]?\\s*,.*?\\)\\s*VALUES\\s*'
                . '\\(\\s*[\'"]'
                . $quotedName
                . '[\'"]\\s*,.*\\)\\s*;?\\s*$~is',
                $statement,
            ) === 1;

            if ($isOptionUpdate || $isOptionInsert) {
                return true;
            }
        }

        return false;
    }

    private function logBlockedQueryCaller(string $statement): void
    {
        // Keep transient payloads and other SQL values out of the diagnostic log.
        $diagnosticQuery = preg_replace(
            '~(\\boption_value\\s*=\\s*)(?:\\'(?:\\\\\\'|\\'\\'|[^\\'])*\\'|"(?:""|[^"])*")~is',
            '$1[REDACTED]',
            $statement,
        ) ?? $statement;

        error_log(
            'Theme Component Library Preview blocked SQL statement: '
            . substr($diagnosticQuery, 0, 2000),
        );
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);
        $frames = [];

        foreach ($trace as $frame) {
            $file = $frame['file'] ?? null;
            if (!is_string($file)) {
                continue;
            }

            $callable = '';
            if (isset($frame['class'])) {
                $callable .= $frame['class'] . ($frame['type'] ?? '::');
            }
            $callable .= $frame['function'] ?? '';

            $frames[] = sprintf(
                '%s:%d%s',
                $file,
                $frame['line'] ?? 0,
                $callable !== '' ? ' (' . $callable . ')' : '',
            );

            if (count($frames) >= 8) {
                break;
            }
        }

        error_log(
            'Theme Component Library Preview blocked a database write. Caller stack: '
            . ($frames !== [] ? implode(' <- ', $frames) : 'unavailable'),
        );
    }
}
