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
