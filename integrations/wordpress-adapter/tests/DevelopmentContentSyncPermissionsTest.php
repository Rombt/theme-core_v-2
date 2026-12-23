<?php

declare(strict_types=1);

final class DevelopmentContentSyncPermissionsTest extends WP_UnitTestCase
{
    private const PROJECT_ID = 'permissions-integration-test';

    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        do_action('rest_api_init', rest_get_server());
    }

    public function testEditorIsRejectedBeforeManagedPagesOrAttachmentsCanBeChangedOrDeleted(): void
    {
        $managedPageId = $this->createManagedPage('managed-page', 'Original title');
        $stalePageId = $this->createManagedPage('stale-page', 'Stale page');
        $attachmentId = $this->createManagedAttachment('stale-media');

        $editorId = self::factory()->user->create(['role' => 'editor']);
        wp_set_current_user($editorId);

        $response = $this->synchronize([
            [
                'id' => 'managed-page',
                'title' => 'Unauthorized replacement',
                'content' => '<p>Changed</p>',
                'slug' => 'changed',
                'status' => 'published',
                'template' => null,
            ],
            [
                'id' => 'new-page',
                'title' => 'Must not be created',
                'content' => '<p>Must not be created</p>',
                'slug' => 'new-page',
                'status' => 'published',
                'template' => null,
            ],
        ]);

        self::assertSame(403, $response->get_status());
        self::assertSame('templix_forbidden', $response->get_data()['code']);
        self::assertSame('Original title', get_the_title($managedPageId));
        self::assertSame('managed-page', get_post_field('post_name', $managedPageId));
        self::assertNotNull(get_post($stalePageId));
        self::assertNotNull(get_post($attachmentId));
        self::assertSame(0, $this->managedObjectId('page', 'new-page'));
    }

    public function testUnauthenticatedRequestIsRejectedWithoutMutatingManagedObjects(): void
    {
        $managedPageId = $this->createManagedPage('managed-page', 'Original title');
        $stalePageId = $this->createManagedPage('stale-page', 'Stale page');
        $attachmentId = $this->createManagedAttachment('stale-media');

        wp_set_current_user(0);

        $response = $this->synchronize([]);

        self::assertSame(401, $response->get_status());
        self::assertSame('templix_unauthenticated', $response->get_data()['code']);
        self::assertSame('Original title', get_the_title($managedPageId));
        self::assertNotNull(get_post($stalePageId));
        self::assertNotNull(get_post($attachmentId));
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

    private function createManagedPage(string $identity, string $title): int
    {
        $postId = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => $title,
            'post_name' => $identity,
        ]);
        update_post_meta($postId, '_templix_sync_identity', $identity);
        update_post_meta($postId, '_templix_sync_project', self::PROJECT_ID);

        return $postId;
    }

    private function createManagedAttachment(string $identity): int
    {
        $attachmentId = self::factory()->post->create([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_title' => 'Managed attachment',
            'post_mime_type' => 'image/png',
        ]);
        update_post_meta($attachmentId, '_templix_sync_identity', $identity);
        update_post_meta($attachmentId, '_templix_sync_project', self::PROJECT_ID);

        return $attachmentId;
    }

    private function managedObjectId(string $type, string $identity): int
    {
        $ids = get_posts([
            'post_type' => $type,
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
