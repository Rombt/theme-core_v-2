<?php

declare(strict_types=1);

namespace Tests\ThemeComponentLibrary;

use Rombt\ThemeComponentLibrary\Preview\PreviewReadOnlyGuard;
use RuntimeException;
use WP_UnitTestCase;

final class PreviewReadOnlyGuardTest extends WP_UnitTestCase
{
    public function testAllowsReadOnlyQueries(): void
    {
        $guard = new PreviewReadOnlyGuard();

        self::assertSame('SELECT * FROM wp_posts', $guard->guardQuery('SELECT * FROM wp_posts'));
    }


    public function testAllowsWordPressGlobalStylesTransientUpdate(): void
    {
        $query = "UPDATE `wp_5_options` SET `option_value` = 'serialized-cache' "
            . "WHERE `option_name` = '_transient_wp_styles_for_blocks'";

        self::assertSame($query, (new PreviewReadOnlyGuard())->guardQuery($query));
    }

    public function testAllowsGlobalStylesTransientTimeoutUpdate(): void
    {
        $query = "UPDATE `wp_5_options` SET `option_value` = '123' "
            . "WHERE `option_name` = '_transient_timeout_wp_styles_for_blocks'";

        self::assertSame($query, (new PreviewReadOnlyGuard())->guardQuery($query));
    }

    public function testBlocksOtherTransientUpdates(): void
    {
        $query = "UPDATE `wp_5_options` SET `option_value` = 'value' "
            . "WHERE `option_name` = '_transient_unrelated'";

        $this->expectException(RuntimeException::class);
        (new PreviewReadOnlyGuard())->guardQuery($query);
    }

    public function testBlocksDatabaseMutationQueries(): void
    {
        $this->expectException(RuntimeException::class);

        (new PreviewReadOnlyGuard())->guardQuery('UPDATE wp_options SET option_value = 1');
    }

    public function testGuardRemovesQueryFilterWhenCallbackThrows(): void
    {
        $guard = new PreviewReadOnlyGuard();

        try {
            $guard->run(static function (): void {
                throw new RuntimeException('callback failed');
            });
            self::fail('Expected callback exception.');
        } catch (RuntimeException $exception) {
            self::assertSame('callback failed', $exception->getMessage());
            self::assertFalse(has_filter('query', [$guard, 'guardQuery']));
        }
    }

    public function testRemovesQueryFilterAfterExecution(): void
    {
        $guard = new PreviewReadOnlyGuard();

        try {
            $guard->run(static function (): void {
                global $wpdb;
                $wpdb->query('UPDATE wp_options SET option_value = 1');
            });
            self::fail('The Preview read-only guard did not block the database write.');
        } catch (RuntimeException) {
            self::assertFalse(has_filter('query', [$guard, 'guardQuery']));
        }
    }
}
