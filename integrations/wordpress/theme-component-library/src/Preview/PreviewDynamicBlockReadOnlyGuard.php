<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

/**
 * Applies the SQL read-only guard only while registered dynamic Block callbacks run.
 *
 * WordPress rendering hooks and the rest of do_blocks() remain outside the guard,
 * because core may legitimately update internal caches (for example global styles transients).
 */
final readonly class PreviewDynamicBlockReadOnlyGuard
{
    public function run(callable $callback): mixed
    {
        if (!class_exists('\WP_Block_Type_Registry')) {
            return $callback();
        }

        $registry = \WP_Block_Type_Registry::get_instance();
        $originalCallbacks = [];

        foreach ($registry->get_all_registered() as $blockType) {
            if (!is_object($blockType) || !isset($blockType->render_callback) || !is_callable($blockType->render_callback)) {
                continue;
            }

            $original = $blockType->render_callback;
            $originalCallbacks[] = [$blockType, $original];
            $blockType->render_callback = static function (...$arguments) use ($original): mixed {
                return (new PreviewReadOnlyGuard())->run(
                    static fn (): mixed => $original(...$arguments),
                );
            };
        }

        try {
            return $callback();
        } finally {
            foreach ($originalCallbacks as [$blockType, $original]) {
                $blockType->render_callback = $original;
            }
        }
    }
}
