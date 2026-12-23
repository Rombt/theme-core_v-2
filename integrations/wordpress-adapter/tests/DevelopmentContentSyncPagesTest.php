<?php

declare(strict_types=1);

final class DevelopmentContentSyncPagesTest extends WP_UnitTestCase
{
    private const PROJECT_ID = 'pages-integration-test';

    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        do_action('rest_api_init', rest_get_server());
    }

    public function testCreatesSkipsUpdatesAndOverwritesManualChangesToManagedPages(): void
    {
        $page = [
            'id' => 'about',
            'title' => 'About us',
            'content' => '<p>Initial content</p>',
            'slug' => 'about',
            'status' => 'published',
        ];

        $created = $this->synchronize([$page]);
        self::assertSame(200, $created->get_status());
        self::assertSame(1, $created->get_data()['summary']['succeeded']);

        $pageId = $this->managedPageId('about');
        self::assertGreaterThan(0, $pageId);
        self::assertSame('About us', get_the_title($pageId));
        self::assertSame('<p>Initial content</p>', get_post_field('post_content', $pageId));
        self::assertSame('publish', get_post_status($pageId));

        $repeat = $this->synchronize([$page]);
        self::assertSame(200, $repeat->get_status());
        self::assertSame(1, $repeat->get_data()['summary']['skipped']);
        self::assertSame($pageId, $this->managedPageId('about'));

        wp_update_post([
            'ID' => $pageId,
            'post_title' => 'Manually edited title',
            'post_content' => '<p>Manually edited content</p>',
        ]);

        $resynchronized = $this->synchronize([$page]);
        self::assertSame(200, $resynchronized->get_status());
        self::assertSame(1, $resynchronized->get_data()['summary']['succeeded']);
        self::assertSame('About us', get_the_title($pageId));
        self::assertSame('<p>Initial content</p>', get_post_field('post_content', $pageId));

        $updatedPage = [
            'id' => 'about',
            'title' => 'About our team',
            'content' => '<p>Updated content</p>',
            'slug' => 'our-team',
            'status' => 'draft',
        ];
        $updated = $this->synchronize([$updatedPage]);

        self::assertSame(200, $updated->get_status());
        self::assertSame(1, $updated->get_data()['summary']['succeeded']);
        self::assertSame($pageId, $this->managedPageId('about'));
        self::assertSame('About our team', get_the_title($pageId));
        self::assertSame('<p>Updated content</p>', get_post_field('post_content', $pageId));
        self::assertSame('our-team', get_post_field('post_name', $pageId));
        self::assertSame('draft', get_post_status($pageId));
    }

    public function testDeletesStaleManagedPagesWithoutDeletingUnmanagedPages(): void
    {
        $created = $this->synchronize([[
            'id' => 'managed-page',
            'title' => 'Managed page',
            'content' => '<p>Managed</p>',
            'slug' => 'managed-page',
            'status' => 'published',
        ]]);
        self::assertSame(200, $created->get_status());

        $managedPageId = $this->managedPageId('managed-page');
        $unmanagedPageId = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Unmanaged page',
        ]);

        $deleted = $this->synchronize([]);

        self::assertSame(200, $deleted->get_status());
        self::assertNull(get_post($managedPageId));
        self::assertNotNull(get_post($unmanagedPageId));
        self::assertSame(1, $deleted->get_data()['summary']['succeeded']);
    }

    public function testPartialFailurePreservesStalePagesAndCanBeRetried(): void
    {
        $this->synchronize([[
            'id' => 'stale-page',
            'title' => 'Stale page',
            'content' => '<p>Stale</p>',
            'slug' => 'stale-page',
            'status' => 'published',
        ]]);
        $stalePageId = $this->managedPageId('stale-page');
        self::assertGreaterThan(0, $stalePageId);

        $partial = $this->synchronize([[
            'id' => 'child',
            'title' => 'Child page',
            'content' => '<p>Child</p>',
            'slug' => 'child',
            'status' => 'published',
            'parent' => 'parent',
        ]]);

        self::assertSame(207, $partial->get_status());
        self::assertSame('partial', $partial->get_data()['status']);
        self::assertSame(1, $partial->get_data()['summary']['failed']);
        self::assertGreaterThan(0, $this->managedPageId('child'));
        self::assertNotNull(get_post($stalePageId));

        $retried = $this->synchronize([
            [
                'id' => 'parent',
                'title' => 'Parent page',
                'content' => '<p>Parent</p>',
                'slug' => 'parent',
                'status' => 'published',
            ],
            [
                'id' => 'child',
                'title' => 'Child page',
                'content' => '<p>Child</p>',
                'slug' => 'child',
                'status' => 'published',
                'parent' => 'parent',
            ],
        ]);

        self::assertSame(200, $retried->get_status());
        self::assertSame('complete', $retried->get_data()['status']);
        self::assertNull(get_post($stalePageId));

        $parentId = $this->managedPageId('parent');
        $childId = $this->managedPageId('child');
        self::assertGreaterThan(0, $parentId);
        self::assertGreaterThan(0, $childId);
        self::assertSame($parentId, (int) get_post_field('post_parent', $childId));
    }

    private function synchronize(array $pages): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/templix-sync/v1/synchronize');
        $request->set_header('content-type', 'application/json');
        $request->set_body(wp_json_encode([
            'format_version' => 1,
            'project_id' => self::PROJECT_ID,
            'blog_id' => get_current_blog_id(),
            'pages' => $pages,
            'media' => [],
        ]));

        $response = rest_do_request($request);
        self::assertInstanceOf(WP_REST_Response::class, $response);

        return $response;
    }

    private function managedPageId(string $identity): int
    {
        $ids = get_posts([
            'post_type' => 'page',
            'post_status' => 'any',
            'numberposts' => 1,
            'fields' => 'ids',
            'meta_query' => [
                ['key' => '_templix_sync_project', 'value' => self::PROJECT_ID],
                ['key' => '_templix_sync_identity', 'value' => $identity],
            ],
        ]);

        return isset($ids[0]) ? (int) $ids[0] : 0;
    }
}
