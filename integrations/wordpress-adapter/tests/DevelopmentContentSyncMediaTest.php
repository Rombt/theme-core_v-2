<?php

declare(strict_types=1);

final class DevelopmentContentSyncMediaTest extends WP_UnitTestCase
{
    private const PROJECT_ID = 'media-integration-test';

    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        \Templix\WordPressSync\DevelopmentContentSync::register();
        do_action('rest_api_init', rest_get_server());
    }

    public function testCreatesSkipsReplacesAndDeletesManagedMedia(): void
    {
        $png = $this->imageBytes('png');
        $first = $this->synchronize([[
            'id' => 'hero',
            'file_name' => 'hero.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'Hero',
            'alt' => 'Initial alt',
        ]]);
        self::assertSame(200, $first->get_status());

        $attachmentId = $this->managedAttachmentId('hero');
        self::assertGreaterThan(0, $attachmentId);
        $oldPath = get_attached_file($attachmentId);
        self::assertFileExists($oldPath);

        $repeat = $this->synchronize([[
            'id' => 'hero',
            'file_name' => 'hero.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'Hero',
            'alt' => 'Initial alt',
        ]]);
        self::assertSame(200, $repeat->get_status());
        self::assertSame(1, $repeat->get_data()['summary']['skipped']);

        $jpeg = $this->imageBytes('jpeg');
        $replacement = $this->synchronize([[
            'id' => 'hero',
            'file_name' => 'hero.jpg',
            'mime_type' => 'image/jpeg',
            'content_base64' => base64_encode($jpeg),
            'title' => 'Updated hero',
            'alt' => 'Updated alt',
        ]]);
        self::assertSame(200, $replacement->get_status());
        self::assertSame('image/jpeg', get_post_mime_type($attachmentId));
        self::assertSame('Updated hero', get_the_title($attachmentId));
        self::assertSame('Updated alt', get_post_meta($attachmentId, '_wp_attachment_image_alt', true));
        self::assertFileDoesNotExist($oldPath);
        self::assertFileExists(get_attached_file($attachmentId));

        $replacementPath = get_attached_file($attachmentId);
        $metadataOnly = $this->synchronize([[
            'id' => 'hero',
            'file_name' => 'hero.jpg',
            'mime_type' => 'image/jpeg',
            'content_base64' => base64_encode($jpeg),
            'title' => 'Metadata only update',
            'alt' => 'Metadata-only alt',
        ]]);
        self::assertSame(200, $metadataOnly->get_status());
        self::assertSame($replacementPath, get_attached_file($attachmentId));
        self::assertSame('Metadata only update', get_the_title($attachmentId));
        self::assertSame('Metadata-only alt', get_post_meta($attachmentId, '_wp_attachment_image_alt', true));

        $deleted = $this->synchronize([]);
        self::assertSame(200, $deleted->get_status());
        self::assertNull(get_post($attachmentId));
    }

    public function testFailedReplacementRestoresPreviousFileAndCanBeRetried(): void
    {
        $png = $this->imageBytes('png');
        $created = $this->synchronize([[
            'id' => 'rollback-hero',
            'file_name' => 'rollback-hero.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
        ]]);
        self::assertSame(200, $created->get_status());

        $attachmentId = $this->managedAttachmentId('rollback-hero');
        $oldPath = get_attached_file($attachmentId);
        self::assertFileExists($oldPath);

        $jpeg = $this->imageBytes('jpeg');
        add_filter('wp_generate_attachment_metadata', '__return_false', 999);
        try {
            $failed = $this->synchronize([[
                'id' => 'rollback-hero',
                'file_name' => 'rollback-hero.jpg',
                'mime_type' => 'image/jpeg',
                'content_base64' => base64_encode($jpeg),
            ]]);
        } finally {
            remove_filter('wp_generate_attachment_metadata', '__return_false', 999);
        }

        self::assertSame(207, $failed->get_status());
        self::assertSame($oldPath, get_attached_file($attachmentId));
        self::assertFileExists($oldPath);
        self::assertSame('image/png', get_post_mime_type($attachmentId));

        $retried = $this->synchronize([[
            'id' => 'rollback-hero',
            'file_name' => 'rollback-hero.jpg',
            'mime_type' => 'image/jpeg',
            'content_base64' => base64_encode($jpeg),
        ]]);
        self::assertSame(200, $retried->get_status());
        self::assertSame('image/jpeg', get_post_mime_type($attachmentId));
        self::assertFileDoesNotExist($oldPath);
    }

    public function testMultisiteMediaOwnershipIsIsolatedByBlog(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Run this test in a WordPress Multisite test installation.');
        }

        $mainBlogId = get_current_blog_id();
        $targetBlogId = (int) self::factory()->blog->create();
        grant_super_admin(get_current_user_id());
        $media = [[
            'id' => 'shared-identity',
            'file_name' => 'shared-identity.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($this->imageBytes('png')),
        ]];

        self::assertSame(200, $this->synchronize($media, $mainBlogId)->get_status());
        $mainAttachmentId = $this->managedAttachmentId('shared-identity');
        self::assertGreaterThan(0, $mainAttachmentId);

        self::assertSame(200, $this->synchronize($media, $targetBlogId)->get_status());
        switch_to_blog($targetBlogId);
        try {
            $targetAttachmentId = $this->managedAttachmentId('shared-identity');
            self::assertGreaterThan(0, $targetAttachmentId);
            self::assertNotSame($mainAttachmentId, $targetAttachmentId);
        } finally {
            restore_current_blog();
        }

        self::assertSame(200, $this->synchronize([], $targetBlogId)->get_status());
        self::assertNotNull(get_post($mainAttachmentId));

        switch_to_blog($targetBlogId);
        try {
            self::assertNull(get_post($targetAttachmentId));
        } finally {
            restore_current_blog();
        }
    }

    public function testDoesNotDeleteUnmanagedAttachments(): void
    {
        $unmanagedId = self::factory()->post->create([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_title' => 'Unmanaged attachment',
            'post_mime_type' => 'image/png',
        ]);

        $response = $this->synchronize([]);
        self::assertSame(200, $response->get_status());
        self::assertNotNull(get_post($unmanagedId));
    }

    private function synchronize(array $media, ?int $blogId = null): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/templix-sync/v1/synchronize');
        $request->set_header('content-type', 'application/json');
        $request->set_body(wp_json_encode([
            'format_version' => 1,
            'project_id' => self::PROJECT_ID,
            'blog_id' => $blogId ?? get_current_blog_id(),
            'pages' => [],
            'media' => $media,
        ]));

        $response = rest_do_request($request);
        self::assertInstanceOf(WP_REST_Response::class, $response);

        return $response;
    }

    private function managedAttachmentId(string $identity): int
    {
        $ids = get_posts([
            'post_type' => 'attachment',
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

    private function imageBytes(string $format): string
    {
        if (!function_exists('imagecreatetruecolor') || ($format === 'jpeg' && !function_exists('imagejpeg'))) {
            self::markTestSkipped('The required GD image encoder is unavailable for generated image fixtures.');
        }

        $image = imagecreatetruecolor(2, 2);
        ob_start();
        if ($format === 'jpeg') {
            imagejpeg($image);
        } else {
            imagepng($image);
        }
        $bytes = ob_get_clean();
        imagedestroy($image);

        self::assertIsString($bytes);
        self::assertNotSame('', $bytes);

        return $bytes;
    }
}
