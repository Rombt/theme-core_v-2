<?php

declare(strict_types=1);

final class DevelopmentContentSyncMediaTest extends WP_UnitTestCase
{
    private const PROJECT_ID = 'media-integration-test';

    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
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

    public function testFailedNewMediaCreationCleansStagedFilesAndCanBeRetried(): void
    {
        $png = $this->imageBytes('png');
        $uploadDirectory = wp_upload_dir()['path'];
        $existingFiles = glob($uploadDirectory . DIRECTORY_SEPARATOR . 'new-media-retry*') ?: [];

        add_filter('wp_generate_attachment_metadata', '__return_false', 999);
        try {
            $failed = $this->synchronize([[
                'id' => 'new-media-retry',
                'file_name' => 'new-media-retry.png',
                'mime_type' => 'image/png',
                'content_base64' => base64_encode($png),
                'title' => 'New media retry',
            ]]);
        } finally {
            remove_filter('wp_generate_attachment_metadata', '__return_false', 999);
        }

        self::assertSame(207, $failed->get_status());
        self::assertSame(0, $this->managedAttachmentId('new-media-retry'));
        self::assertSame($existingFiles, glob($uploadDirectory . DIRECTORY_SEPARATOR . 'new-media-retry*') ?: []);

        $retried = $this->synchronize([[
            'id' => 'new-media-retry',
            'file_name' => 'new-media-retry.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'New media retry',
        ]]);
        self::assertSame(200, $retried->get_status());
        $attachmentId = $this->managedAttachmentId('new-media-retry');
        self::assertGreaterThan(0, $attachmentId);
        self::assertSame(1, count(get_posts([
            'post_type' => 'attachment',
            'post_status' => 'any',
            'numberposts' => -1,
            'fields' => 'ids',
            'meta_query' => [
                ['key' => '_templix_sync_project', 'value' => self::PROJECT_ID],
                ['key' => '_templix_sync_identity', 'value' => 'new-media-retry'],
            ],
        ])));
    }

    public function testFailedNewMediaOwnershipPersistenceCleansStagedFilesAndCanBeRetried(): void
    {
        $png = $this->imageBytes('png');
        $uploadDirectory = wp_upload_dir()['path'];
        $existingFiles = glob($uploadDirectory . DIRECTORY_SEPARATOR . 'ownership-cleanup-retry*') ?: [];

        $rejectProjectOwnershipOnce = null;
        $rejectProjectOwnershipOnce = static function ($check, $objectId, string $metaKey) use (&$rejectProjectOwnershipOnce) {
            if ($metaKey === '_templix_sync_project') {
                remove_filter('add_post_metadata', $rejectProjectOwnershipOnce, 10);
                return false;
            }

            return $check;
        };
        add_filter('add_post_metadata', $rejectProjectOwnershipOnce, 10, 3);

        $failed = $this->synchronize([[
            'id' => 'ownership-cleanup-retry',
            'file_name' => 'ownership-cleanup-retry.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'Ownership cleanup retry',
        ]]);

        self::assertSame(207, $failed->get_status());
        self::assertSame(0, $this->managedAttachmentId('ownership-cleanup-retry'));
        self::assertSame($existingFiles, glob($uploadDirectory . DIRECTORY_SEPARATOR . 'ownership-cleanup-retry*') ?: []);

        $retried = $this->synchronize([[
            'id' => 'ownership-cleanup-retry',
            'file_name' => 'ownership-cleanup-retry.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'Ownership cleanup retry',
        ]]);

        self::assertSame(200, $retried->get_status());
        self::assertGreaterThan(0, $this->managedAttachmentId('ownership-cleanup-retry'));
    }

    public function testFailedReplacementRestoresPreviousFileAndCanBeRetried(): void
    {
        $png = $this->imageBytes('png');
        $created = $this->synchronize([[
            'id' => 'rollback-hero',
            'file_name' => 'rollback-hero.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'Original title',
            'caption' => 'Original caption',
            'description' => 'Original description',
            'alt' => 'Original alt',
        ]]);
        self::assertSame(200, $created->get_status());

        $attachmentId = $this->managedAttachmentId('rollback-hero');
        $oldPath = get_attached_file($attachmentId);
        $oldMetadata = wp_get_attachment_metadata($attachmentId);
        $oldFileHash = hash_file('sha256', $oldPath);
        self::assertFileExists($oldPath);

        $jpeg = $this->imageBytes('jpeg');
        add_filter('wp_generate_attachment_metadata', '__return_false', 999);
        try {
            $failed = $this->synchronize([[
                'id' => 'rollback-hero',
                'file_name' => 'rollback-hero.jpg',
                'mime_type' => 'image/jpeg',
                'content_base64' => base64_encode($jpeg),
                'title' => 'Replacement title',
                'caption' => 'Replacement caption',
                'description' => 'Replacement description',
                'alt' => 'Replacement alt',
            ]]);
        } finally {
            remove_filter('wp_generate_attachment_metadata', '__return_false', 999);
        }

        self::assertSame(207, $failed->get_status());
        self::assertSame($oldPath, get_attached_file($attachmentId));
        self::assertFileExists($oldPath);
        self::assertSame('image/png', get_post_mime_type($attachmentId));
        self::assertSame('Original title', get_the_title($attachmentId));
        self::assertSame('Original caption', get_post_field('post_excerpt', $attachmentId));
        self::assertSame('Original description', get_post_field('post_content', $attachmentId));
        self::assertSame('Original alt', get_post_meta($attachmentId, '_wp_attachment_image_alt', true));
        self::assertSame($oldMetadata, wp_get_attachment_metadata($attachmentId));
        self::assertSame($oldFileHash, hash_file('sha256', $oldPath));
        self::assertFileExists($oldPath);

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

    public function testMetadataOnlyUpdateFailureRestoresPreviousMetadataAndCanBeRetried(): void
    {
        $png = $this->imageBytes('png');
        $created = $this->synchronize([[
            'id' => 'metadata-rollback',
            'file_name' => 'metadata-rollback.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'Original title',
            'caption' => 'Original caption',
            'description' => 'Original description',
            'alt' => 'Original alt',
        ]]);
        self::assertSame(200, $created->get_status());
        $attachmentId = $this->managedAttachmentId('metadata-rollback');
        $originalPath = get_attached_file($attachmentId);
        $originalMetadata = wp_get_attachment_metadata($attachmentId);

        $rejectAltOnce = null;
        $rejectAltOnce = static function ($check, int $objectId, string $metaKey) use (&$rejectAltOnce, $attachmentId) {
            if ($objectId === $attachmentId && $metaKey === '_wp_attachment_image_alt') {
                remove_filter('update_post_metadata', $rejectAltOnce, 10);
                return false;
            }
            return $check;
        };
        add_filter('update_post_metadata', $rejectAltOnce, 10, 3);
        $failed = $this->synchronize([[
            'id' => 'metadata-rollback',
            'file_name' => 'metadata-rollback.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'Changed title',
            'caption' => 'Changed caption',
            'description' => 'Changed description',
            'alt' => 'Changed alt',
        ]]);

        self::assertSame(207, $failed->get_status());
        self::assertSame('Original title', get_the_title($attachmentId));
        self::assertSame('Original caption', get_post_field('post_excerpt', $attachmentId));
        self::assertSame('Original description', get_post_field('post_content', $attachmentId));
        self::assertSame('Original alt', get_post_meta($attachmentId, '_wp_attachment_image_alt', true));
        self::assertSame($originalPath, get_attached_file($attachmentId));
        self::assertSame($originalMetadata, wp_get_attachment_metadata($attachmentId));

        $retried = $this->synchronize([[
            'id' => 'metadata-rollback',
            'file_name' => 'metadata-rollback.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
            'title' => 'Changed title',
            'caption' => 'Changed caption',
            'description' => 'Changed description',
            'alt' => 'Changed alt',
        ]]);
        self::assertSame(200, $retried->get_status());
        self::assertSame('Changed title', get_the_title($attachmentId));
        self::assertSame('Changed caption', get_post_field('post_excerpt', $attachmentId));
        self::assertSame('Changed description', get_post_field('post_content', $attachmentId));
        self::assertSame('Changed alt', get_post_meta($attachmentId, '_wp_attachment_image_alt', true));
    }

    public function testStaleAttachmentDeletionFailureCanBeRetried(): void
    {
        $png = $this->imageBytes('png');
        $this->synchronize([[
            'id' => 'delete-retry-media',
            'file_name' => 'delete-retry-media.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode($png),
        ]]);
        $attachmentId = $this->managedAttachmentId('delete-retry-media');
        self::assertGreaterThan(0, $attachmentId);
        $path = get_attached_file($attachmentId);

        $rejectDeletion = static function ($delete, WP_Post $post) use ($attachmentId) {
            return (int) $post->ID === $attachmentId ? false : $delete;
        };
        add_filter('pre_delete_attachment', $rejectDeletion, 10, 2);
        try {
            $failed = $this->synchronize([]);
        } finally {
            remove_filter('pre_delete_attachment', $rejectDeletion, 10);
        }

        self::assertSame(207, $failed->get_status());
        self::assertNotNull(get_post($attachmentId));
        self::assertFileExists($path);

        $retried = $this->synchronize([]);
        self::assertSame(200, $retried->get_status());
        self::assertNull(get_post($attachmentId));
        self::assertFileDoesNotExist($path);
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

        self::assertIsString($bytes);
        self::assertNotSame('', $bytes);

        return $bytes;
    }
}
