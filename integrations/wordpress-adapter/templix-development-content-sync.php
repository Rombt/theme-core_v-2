<?php
/**
 * Plugin Name: Templix Development Content Sync
 * Description: Synchronizes explicitly managed development pages and image attachments from Theme Core v2.
 * Version: 0.1.0
 * Requires PHP: 8.4
 * Requires at least: 6.5
 * License: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Templix\WordPressSync;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

final class DevelopmentContentSync
{
    private const REST_NAMESPACE = 'templix-sync/v1';
    private const ROUTE = '/synchronize';
    private const IDENTITY_META = '_templix_sync_identity';
    private const PROJECT_META = '_templix_sync_project';
    private const HASH_META = '_templix_sync_hash';
    private const FILE_NAME_META = '_templix_sync_file_name';
    private const MAX_MEDIA_FILE_BYTES = 5 * 1024 * 1024;
    private const MAX_TOTAL_MEDIA_BYTES = 10 * 1024 * 1024;
    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        add_action('rest_api_init', static function (): void {
            register_rest_route(self::REST_NAMESPACE, self::ROUTE, [
                'methods' => 'POST',
                'callback' => [self::class, 'synchronize'],
                'permission_callback' => [self::class, 'authorizeRequest'],
            ]);
        });
    }

    /**
     * Authorize the request before declaration validation or any synchronization work.
     *
     * The capability is evaluated in the requested site's context on Multisite.
     */
    public static function authorizeRequest(WP_REST_Request $request): true|WP_Error
    {
        if (!is_user_logged_in()) {
            return new WP_Error(
                'templix_unauthenticated',
                'Authentication is required to synchronize development content.',
                ['status' => 401],
            );
        }

        $data = $request->get_json_params();
        $blogId = is_array($data) && is_int($data['blog_id'] ?? null)
            ? $data['blog_id']
            : get_current_blog_id();

        if (is_multisite()) {
            // Let the request handler return the canonical unknown-site response.
            if ($blogId < 1 || !get_site($blogId)) {
                return true;
            }

            $switched = $blogId !== get_current_blog_id();
            if ($switched) {
                switch_to_blog($blogId);
            }
        } else {
            // The handler reports a mismatched blog_id as a declaration error.
            if ($blogId !== get_current_blog_id()) {
                return true;
            }
            $switched = false;
        }

        try {
            if (!current_user_can('manage_options')) {
                return new WP_Error(
                    'templix_forbidden',
                    'The authenticated user must have manage_options on the target site.',
                    ['status' => 403],
                );
            }

            return true;
        } finally {
            if ($switched) {
                restore_current_blog();
            }
        }
    }

    public static function synchronize(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $declaration = $request->get_json_params();
        if (!is_array($declaration)) {
            return new WP_Error('templix_invalid_declaration', 'Request body must be a JSON object.', ['status' => 400]);
        }

        $validation = self::validateDeclaration($declaration);
        if (is_wp_error($validation)) {
            return $validation;
        }

        $blogId = $declaration['blog_id'];
        $switched = false;
        if (is_multisite()) {
            if (!get_site($blogId)) {
                return new WP_Error('templix_unknown_site', 'The requested blog_id does not exist.', ['status' => 404]);
            }
            if ($blogId !== get_current_blog_id()) {
                switch_to_blog($blogId);
                $switched = true;
            }
        } elseif ($blogId !== get_current_blog_id()) {
            return new WP_Error('templix_wrong_site', 'blog_id does not match this WordPress site.', ['status' => 400]);
        }

        try {
            if (!current_user_can('manage_options')) {
                return new WP_Error('templix_forbidden', 'The authenticated user must have manage_options on the target site.', ['status' => 403]);
            }

            $lockName = '_templix_sync_lock_' . md5($declaration['project_id']);
            $lockToken = wp_generate_uuid4();
            if (!add_option($lockName, $lockToken, '', false)) {
                return new WP_Error('templix_sync_locked', 'A synchronization for this project is already running on this site.', ['status' => 409]);
            }

            try {
                $result = self::applyDeclaration($declaration);
            } catch (\Throwable $exception) {
                return new WP_Error(
                    'templix_sync_unexpected_failure',
                    'Development Content Sync stopped after an unexpected error: ' . $exception->getMessage(),
                    ['status' => 500],
                );
            } finally {
                if (get_option($lockName) === $lockToken) {
                    delete_option($lockName);
                }
            }

            $status = ($result['failed'] + $result['conflicts']) > 0
                ? ($result['succeeded'] > 0 || $result['skipped'] > 0 ? 'partial' : 'failed')
                : 'complete';

            return new WP_REST_Response([
                'contract_version' => 1,
                'status' => $status,
                'project_id' => $declaration['project_id'],
                'blog_id' => get_current_blog_id(),
                'summary' => [
                    'succeeded' => $result['succeeded'],
                    'skipped' => $result['skipped'],
                    'conflicts' => $result['conflicts'],
                    'failed' => $result['failed'],
                ],
                'operations' => $result['operations'],
            ], ($result['failed'] + $result['conflicts']) > 0 ? 207 : 200);
        } finally {
            if ($switched) {
                restore_current_blog();
            }
        }
    }

    /** @param array<string,mixed> $data */
    private static function validateDeclaration(array $data): true|WP_Error
    {
        if (($data['format_version'] ?? null) !== 1) {
            return new WP_Error('templix_contract_version', 'Unsupported declaration format_version; expected 1.', ['status' => 422]);
        }
        if (!is_string($data['project_id'] ?? null) || !preg_match('/^[a-zA-Z0-9._-]{1,128}$/', $data['project_id'])) {
            return new WP_Error('templix_project_id', 'project_id is missing or invalid.', ['status' => 422]);
        }
        if (!is_int($data['blog_id'] ?? null) || $data['blog_id'] < 1) {
            return new WP_Error('templix_blog_id', 'blog_id must be a positive integer.', ['status' => 422]);
        }
        foreach (['pages', 'media'] as $key) {
            if (!is_array($data[$key] ?? null) || !array_is_list($data[$key])) {
                return new WP_Error('templix_invalid_list', sprintf('%s must be a JSON list.', $key), ['status' => 422]);
            }
        }

        $pageIds = [];
        foreach ($data['pages'] as $index => $page) {
            if (!is_array($page)) {
                return new WP_Error('templix_invalid_page', sprintf('pages[%d] must be an object.', $index), ['status' => 422]);
            }
            foreach (['id', 'title', 'content', 'slug', 'status'] as $field) {
                if (!is_string($page[$field] ?? null)) {
                    return new WP_Error('templix_invalid_page', sprintf('pages[%d].%s must be a string.', $index, $field), ['status' => 422]);
                }
            }
            if (!self::validIdentity($page['id']) || isset($pageIds[$page['id']])) {
                return new WP_Error('templix_invalid_page_identity', sprintf('pages[%d].id is invalid or duplicated.', $index), ['status' => 422]);
            }
            $pageIds[$page['id']] = true;
            if ($page['slug'] === '' || !in_array($page['status'], ['published', 'draft', 'unpublished'], true)) {
                return new WP_Error('templix_invalid_page', sprintf('pages[%d] has an invalid slug or status.', $index), ['status' => 422]);
            }
            if (isset($page['parent']) && !is_string($page['parent'])) {
                return new WP_Error('templix_invalid_page', sprintf('pages[%d].parent must be a string or null.', $index), ['status' => 422]);
            }
            if (!array_key_exists('template', $page)) {
                return new WP_Error('templix_invalid_page', sprintf('pages[%d].template is required; use null when no custom template is assigned.', $index), ['status' => 422]);
            }
            if ($page['template'] !== null && !is_string($page['template'])) {
                return new WP_Error('templix_invalid_page', sprintf('pages[%d].template must be a string or null.', $index), ['status' => 422]);
            }
        }

        $mediaIds = [];
        $totalMediaBytes = 0;
        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        foreach ($data['media'] as $index => $media) {
            if (!is_array($media)) {
                return new WP_Error('templix_invalid_media', sprintf('media[%d] must be an object.', $index), ['status' => 422]);
            }
            foreach (['id', 'file_name', 'mime_type', 'content_base64'] as $field) {
                if (!is_string($media[$field] ?? null)) {
                    return new WP_Error('templix_invalid_media', sprintf('media[%d].%s must be a string.', $index, $field), ['status' => 422]);
                }
            }
            if (!self::validIdentity($media['id']) || isset($mediaIds[$media['id']])) {
                return new WP_Error('templix_invalid_media_identity', sprintf('media[%d].id is invalid or duplicated.', $index), ['status' => 422]);
            }
            $mediaIds[$media['id']] = true;
            if (
                $media['file_name'] === ''
                || trim($media['file_name']) !== $media['file_name']
                || basename($media['file_name']) !== $media['file_name']
                || in_array($media['file_name'], ['.', '..'], true)
                || preg_match('/[<>:"\\/\\\\|?*\\x00-\\x1f\\x7f]/', $media['file_name']) === 1
                || preg_match('/\\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\\.|$)/i', $media['file_name']) === 1
            ) {
                return new WP_Error('templix_invalid_media', sprintf('media[%d].file_name is invalid.', $index), ['status' => 422]);
            }
            foreach (['title', 'alt', 'caption', 'description'] as $field) {
                if (array_key_exists($field, $media) && !is_string($media[$field])) {
                    return new WP_Error('templix_invalid_media', sprintf('media[%d].%s must be a string.', $index, $field), ['status' => 422]);
                }
            }
            $extensionsByMime = [
                'image/jpeg' => ['jpg', 'jpeg'],
                'image/png' => ['png'],
                'image/gif' => ['gif'],
                'image/webp' => ['webp'],
            ];
            $extension = strtolower(pathinfo($media['file_name'], PATHINFO_EXTENSION));
            if (!in_array($extension, $extensionsByMime[$media['mime_type']] ?? [], true)) {
                return new WP_Error('templix_media_extension_mismatch', sprintf('media[%d].file_name extension does not match mime_type.', $index), ['status' => 422]);
            }
            $bytes = base64_decode($media['content_base64'], true);
            if ($bytes === false || $bytes === '' || base64_encode($bytes) !== $media['content_base64']) {
                return new WP_Error('templix_invalid_media_data', sprintf('media[%d].content_base64 must be canonical, non-empty Base64.', $index), ['status' => 422]);
            }
            $fileSize = strlen($bytes);
            if ($fileSize > self::MAX_MEDIA_FILE_BYTES) {
                return new WP_Error('templix_media_too_large', sprintf('media[%d] exceeds the maximum file size of %d bytes.', $index, self::MAX_MEDIA_FILE_BYTES), ['status' => 413]);
            }
            $totalMediaBytes += $fileSize;
            if ($totalMediaBytes > self::MAX_TOTAL_MEDIA_BYTES) {
                return new WP_Error('templix_media_payload_too_large', sprintf('Media declaration exceeds the maximum total size of %d bytes.', self::MAX_TOTAL_MEDIA_BYTES), ['status' => 413]);
            }
            $detectedMimeType = $fileInfo->buffer($bytes);
            if (!is_string($detectedMimeType) || $detectedMimeType !== $media['mime_type']) {
                return new WP_Error('templix_media_mime_mismatch', sprintf('media[%d] bytes do not match the declared MIME type.', $index), ['status' => 422]);
            }
        }

        return true;
    }

    private static function validIdentity(string $identity): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9._:-]{1,191}$/', $identity);
    }

    /** @param array<string,mixed> $declaration
     *  @return array{succeeded:int,skipped:int,conflicts:int,failed:int,operations:list<array<string,mixed>>}
     */
    private static function applyDeclaration(array $declaration): array
    {
        $report = ['succeeded' => 0, 'skipped' => 0, 'conflicts' => 0, 'failed' => 0, 'operations' => []];
        $mediaUrls = [];

        foreach ($declaration['media'] as $media) {
            $result = self::upsertMedia($declaration['project_id'], $media);
            self::record($report, 'media', $media['id'], $result);
            if (isset($result['url'])) {
                $mediaUrls[$media['id']] = $result['url'];
            }
        }

        $pageIds = [];
        $pendingParents = [];
        $pendingTemplates = [];
        foreach ($declaration['pages'] as $page) {
            $content = self::resolveMediaReferences($page['content'], $mediaUrls);
            if (is_wp_error($content)) {
                self::record($report, 'page', $page['id'], ['status' => 'failed', 'message' => $content->get_error_message()]);
                continue;
            }
            $result = self::upsertPage($declaration['project_id'], $page, $content);
            self::record($report, 'page', $page['id'], $result);
            if (isset($result['post_id']) && in_array($result['status'] ?? null, ['success', 'skipped'], true)) {
                $pageIds[$page['id']] = $result['post_id'];
                $pendingParents[$page['id']] = $page['parent'] ?? null;
                $pendingTemplates[$page['id']] = $page['template'] ?? '';
            }
        }

        foreach ($pendingParents as $identity => $parentIdentity) {
            if (!isset($pageIds[$identity])) {
                continue;
            }
            if ($parentIdentity !== null && !isset($pageIds[$parentIdentity])) {
                self::record($report, 'page_parent', $identity, ['status' => 'failed', 'message' => sprintf('Parent page identity "%s" is not present in this declaration.', $parentIdentity)]);
                continue;
            }
            $postId = $pageIds[$identity];
            $parentId = $parentIdentity === null ? 0 : $pageIds[$parentIdentity];
            if ((int) get_post_field('post_parent', $postId) !== $parentId) {
                $updated = wp_update_post(['ID' => $postId, 'post_parent' => $parentId], true);
                $savedParentId = (int) get_post_field('post_parent', $postId);
                if (is_wp_error($updated) || $updated === 0 || $savedParentId !== $parentId) {
                    self::record($report, 'page_parent', $identity, [
                        'status' => 'failed',
                        'message' => is_wp_error($updated)
                            ? $updated->get_error_message()
                            : 'WordPress did not persist the declared parent assignment.',
                        'post_id' => $postId,
                    ]);
                } else {
                    self::record($report, 'page_parent', $identity, ['status' => 'success', 'post_id' => $postId]);
                }
            }
        }

        // Apply page templates only after parent updates. WordPress validates the
        // existing page template during wp_update_post(), so applying a custom
        // template first can make an otherwise valid parent update fail.
        foreach ($pendingTemplates as $identity => $template) {
            $postId = $pageIds[$identity];
            $expectedTemplate = $template === '' ? '' : sanitize_text_field($template);
            if ($expectedTemplate !== '') {
                update_post_meta($postId, '_wp_page_template', $expectedTemplate);
            } else {
                delete_post_meta($postId, '_wp_page_template');
            }

            $savedTemplate = (string) get_post_meta($postId, '_wp_page_template', true);
            if ($savedTemplate !== $expectedTemplate) {
                self::record($report, 'page_template', $identity, [
                    'status' => 'failed',
                    'message' => 'WordPress did not persist the declared Page Template assignment.',
                    'post_id' => $postId,
                ]);
                continue;
            }

            $savedPost = get_post($postId);
            if (!$savedPost) {
                self::record($report, 'page_template', $identity, [
                    'status' => 'failed',
                    'message' => 'The managed Page could not be reloaded after applying its template.',
                    'post_id' => $postId,
                ]);
                continue;
            }

            $pageHash = self::pageHash($savedPost, $savedTemplate);
            update_post_meta($postId, self::HASH_META, $pageHash);
            if (get_post_meta($postId, self::HASH_META, true) !== $pageHash) {
                self::record($report, 'page_state', $identity, [
                    'status' => 'failed',
                    'message' => 'WordPress did not persist the managed Page state hash.',
                    'post_id' => $postId,
                ]);
            }
        }

        // Do not delete stale objects until every desired upsert and parent
        // assignment has succeeded. A failed request can then be retried safely.
        if ($report['failed'] === 0 && $report['conflicts'] === 0) {
            self::deleteStaleManagedObjects('page', $declaration['project_id'], array_column($declaration['pages'], 'id'), $report);
            self::deleteStaleManagedObjects('attachment', $declaration['project_id'], array_column($declaration['media'], 'id'), $report);
        }

        return $report;
    }

    /** @param array<string,mixed> $media
     *  @return array<string,mixed>
     */
    private static function upsertMedia(string $projectId, array $media): array
    {
        $bytes = base64_decode($media['content_base64'], true);
        if ($bytes === false || $bytes === '') {
            return ['status' => 'failed', 'message' => 'Invalid or empty Base64 media content.'];
        }

        $identity = $media['id'];
        $attachmentId = self::findManagedObject('attachment', $projectId, $identity);
        $expectedHash = hash('sha256', $bytes);
        $expectedManagedHash = self::expectedMediaHash($expectedHash, $media);
        $existingPath = $attachmentId ? get_attached_file($attachmentId) : false;
        $existingHash = is_string($existingPath) && is_file($existingPath) ? hash_file('sha256', $existingPath) : null;
        $existingPost = $attachmentId ? get_post($attachmentId) : null;
        $storedFileName = $attachmentId ? get_post_meta($attachmentId, self::FILE_NAME_META, true) : '';
        $existingMimeMatches = $existingPost instanceof \WP_Post && $existingPost->post_mime_type === $media['mime_type'];
        $existingNameMatches = is_string($storedFileName) && $storedFileName === $media['file_name'];
        $actualManagedHash = $attachmentId && is_string($existingHash)
            ? self::mediaManagedHash($attachmentId, $existingHash)
            : null;

        if ($attachmentId && $existingHash === $expectedHash && $existingMimeMatches && $existingNameMatches) {
            if ($actualManagedHash === $expectedManagedHash) {
                return [
                    'status' => 'skipped',
                    'attachment_id' => $attachmentId,
                    'url' => wp_get_attachment_url($attachmentId),
                ];
            }

            if (!($existingPost instanceof \WP_Post)) {
                return ['status' => 'failed', 'message' => 'The existing attachment could not be loaded before metadata update.', 'attachment_id' => $attachmentId];
            }
            $oldAlt = (string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true);
            $oldManagedHash = get_post_meta($attachmentId, self::HASH_META, true);
            if (!self::updateMediaMetadata($attachmentId, $media)) {
                $restored = self::restoreAttachmentDescriptiveMetadata($attachmentId, $existingPost, $oldAlt);
                return [
                    'status' => 'failed',
                    'message' => $restored
                        ? 'Unable to apply declared metadata; the previous attachment metadata was restored.'
                        : 'Unable to apply declared metadata and the previous attachment metadata could not be fully restored.',
                    'attachment_id' => $attachmentId,
                ];
            }
            $updatedManagedHash = self::mediaManagedHash($attachmentId, $expectedHash);
            if ($updatedManagedHash !== $expectedManagedHash) {
                $restored = self::restoreAttachmentDescriptiveMetadata($attachmentId, $existingPost, $oldAlt);
                self::restoreMetaValue($attachmentId, self::HASH_META, $oldManagedHash);
                return [
                    'status' => 'failed',
                    'message' => $restored
                        ? 'The declared attachment metadata did not verify; the previous metadata was restored.'
                        : 'The declared attachment metadata did not verify and rollback could not be fully verified.',
                    'attachment_id' => $attachmentId,
                ];
            }
            update_post_meta($attachmentId, self::HASH_META, $updatedManagedHash);
            if (get_post_meta($attachmentId, self::HASH_META, true) !== $updatedManagedHash) {
                $restored = self::restoreAttachmentDescriptiveMetadata($attachmentId, $existingPost, $oldAlt);
                self::restoreMetaValue($attachmentId, self::HASH_META, $oldManagedHash);
                return [
                    'status' => 'failed',
                    'message' => $restored
                        ? 'Unable to persist the managed attachment hash; the previous metadata was restored.'
                        : 'Unable to persist the managed attachment hash and rollback could not be fully verified.',
                    'attachment_id' => $attachmentId,
                ];
            }

            return [
                'status' => 'success',
                'attachment_id' => $attachmentId,
                'url' => wp_get_attachment_url($attachmentId),
            ];
        }

        $upload = wp_upload_bits(sanitize_file_name($media['file_name']), null, $bytes);
        if (!empty($upload['error']) || !is_string($upload['file'] ?? null) || !is_file($upload['file'])) {
            return ['status' => 'failed', 'message' => (string) ($upload['error'] ?? 'WordPress did not create the uploaded media file.')];
        }

        $newPath = $upload['file'];
        $detectedMimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($newPath);
        $fileType = wp_check_filetype_and_ext($newPath, $media['file_name']);
        if (
            !is_string($detectedMimeType)
            || $detectedMimeType !== $media['mime_type']
            || ($fileType['type'] ?? '') !== $media['mime_type']
            || empty($fileType['ext'])
        ) {
            self::deleteStagedMediaFiles($newPath);
            return ['status' => 'failed', 'message' => 'Uploaded file content, extension and declared MIME type do not match.'];
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';

        if (!$attachmentId) {
            $attachmentId = wp_insert_attachment([
                'post_mime_type' => $media['mime_type'],
                'post_title' => sanitize_text_field($media['title'] ?? pathinfo($media['file_name'], PATHINFO_FILENAME)),
                'post_status' => 'inherit',
            ], $newPath, 0, true);

            if (is_wp_error($attachmentId) || !is_int($attachmentId) || $attachmentId < 1) {
                self::deleteStagedMediaFiles($newPath);
                return ['status' => 'failed', 'message' => is_wp_error($attachmentId) ? $attachmentId->get_error_message() : 'Unable to create the attachment.'];
            }

            $metadata = wp_generate_attachment_metadata($attachmentId, $newPath);
            if (!is_array($metadata) || $metadata === []) {
                self::logMediaCleanupDiagnostic('before_attachment_delete', [
                    'attachment_id' => $attachmentId,
                    'staged_path' => $newPath,
                    'attached_path' => get_attached_file($attachmentId),
                    'attached_file_exists' => is_string(get_attached_file($attachmentId)) && is_file(get_attached_file($attachmentId)),
                ]);
                $deleted = wp_delete_attachment($attachmentId, true);
                $remainingFiles = self::deleteStagedMediaFiles($newPath, $metadata);
                $message = 'WordPress could not generate attachment metadata.';
                if ($deleted === false) {
                    $message .= ' WordPress could not remove the incomplete attachment record.';
                }
                if ($remainingFiles !== []) {
                    $message .= ' Staged-file cleanup was incomplete; remaining files: ' . implode(', ', $remainingFiles) . '.';
                }
                return ['status' => 'failed', 'message' => $message, 'attachment_id' => $attachmentId];
            }
            wp_update_attachment_metadata($attachmentId, $metadata);
            $savedMetadata = wp_get_attachment_metadata($attachmentId);
            if (!is_array($savedMetadata) || $savedMetadata !== $metadata || !self::updateMediaMetadata($attachmentId, $media)) {
                self::logMediaCleanupDiagnostic('before_attachment_delete', [
                    'attachment_id' => $attachmentId,
                    'staged_path' => $newPath,
                    'attached_path' => get_attached_file($attachmentId),
                    'attached_file_exists' => is_string(get_attached_file($attachmentId)) && is_file(get_attached_file($attachmentId)),
                ]);
                $deleted = wp_delete_attachment($attachmentId, true);
                $remainingFiles = self::deleteStagedMediaFiles($newPath, $metadata);
                $message = 'The new attachment metadata could not be persisted and verified.';
                if ($deleted === false) {
                    $message .= ' WordPress could not remove the incomplete attachment record.';
                }
                if ($remainingFiles !== []) {
                    $message .= ' Staged-file cleanup was incomplete; remaining files: ' . implode(', ', $remainingFiles) . '.';
                }
                return ['status' => 'failed', 'message' => $message, 'attachment_id' => $attachmentId];
            }

            update_post_meta($attachmentId, self::IDENTITY_META, $identity);
            update_post_meta($attachmentId, self::PROJECT_META, $projectId);
            update_post_meta($attachmentId, self::FILE_NAME_META, $media['file_name']);
            $managedHash = self::mediaManagedHash($attachmentId, $expectedHash);
            update_post_meta($attachmentId, self::HASH_META, $managedHash);
            if (
                get_post_meta($attachmentId, self::IDENTITY_META, true) !== $identity
                || get_post_meta($attachmentId, self::PROJECT_META, true) !== $projectId
                || get_post_meta($attachmentId, self::FILE_NAME_META, true) !== $media['file_name']
                || get_post_meta($attachmentId, self::HASH_META, true) !== $managedHash
            ) {
                self::logMediaCleanupDiagnostic('before_attachment_delete', [
                    'attachment_id' => $attachmentId,
                    'staged_path' => $newPath,
                    'attached_path' => get_attached_file($attachmentId),
                    'attached_file_exists' => is_string(get_attached_file($attachmentId)) && is_file(get_attached_file($attachmentId)),
                ]);
                $deleted = wp_delete_attachment($attachmentId, true);
                $remainingFiles = self::deleteStagedMediaFiles($newPath, $metadata);
                $message = 'Unable to persist managed attachment ownership metadata.';
                if ($deleted === false) {
                    $message .= ' WordPress could not remove the incomplete attachment record.';
                }
                if ($remainingFiles !== []) {
                    $message .= ' Staged-file cleanup was incomplete; remaining files: ' . implode(', ', $remainingFiles) . '.';
                }
                return ['status' => 'failed', 'message' => $message, 'attachment_id' => $attachmentId];
            }

            return ['status' => 'success', 'attachment_id' => $attachmentId, 'url' => wp_get_attachment_url($attachmentId)];
        }

        $oldPath = is_string($existingPath) ? $existingPath : '';
        $oldFileHash = $oldPath !== '' && is_file($oldPath) ? hash_file('sha256', $oldPath) : null;
        $oldMetadata = wp_get_attachment_metadata($attachmentId);
        $oldPost = get_post($attachmentId);
        $oldAlt = (string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true);
        $oldFileName = get_post_meta($attachmentId, self::FILE_NAME_META, true);
        $oldManagedHash = get_post_meta($attachmentId, self::HASH_META, true);
        if (!($oldPost instanceof \WP_Post)) {
            self::deleteStagedMediaFiles($newPath);
            return ['status' => 'failed', 'message' => 'The managed attachment could not be loaded before replacement.', 'attachment_id' => $attachmentId];
        }

        $attached = update_attached_file($attachmentId, $newPath);
        $attachedPath = get_attached_file($attachmentId);
        $postUpdate = wp_update_post(['ID' => $attachmentId, 'post_mime_type' => $media['mime_type']], true);
        $newMetadata = false;
        if ((!$attached && $attachedPath !== $newPath) || is_wp_error($postUpdate) || $postUpdate === 0 || get_post_type($attachmentId) !== 'attachment') {
            $newMetadata = false;
        } else {
            $updatedPost = get_post($attachmentId);
            if ($updatedPost instanceof \WP_Post && $updatedPost->post_mime_type === $media['mime_type']) {
                $newMetadata = wp_generate_attachment_metadata($attachmentId, $newPath);
            }
        }

        $replacementValid = is_array($newMetadata) && $newMetadata !== [];
        if ($replacementValid) {
            wp_update_attachment_metadata($attachmentId, $newMetadata);
            $savedMetadata = wp_get_attachment_metadata($attachmentId);
            $replacementValid = is_array($savedMetadata)
                && $savedMetadata === $newMetadata
                && self::updateMediaMetadata($attachmentId, $media);
        }
        if ($replacementValid) {
            update_post_meta($attachmentId, self::FILE_NAME_META, $media['file_name']);
            $managedHash = self::mediaManagedHash($attachmentId, $expectedHash);
            update_post_meta($attachmentId, self::HASH_META, $managedHash);
            $replacementValid = get_post_meta($attachmentId, self::FILE_NAME_META, true) === $media['file_name']
                && get_post_meta($attachmentId, self::HASH_META, true) === $managedHash;
        }

        if (!$replacementValid) {
            $restored = self::restoreAttachmentState(
                $attachmentId,
                $oldPath,
                $oldFileHash,
                $oldPost,
                $oldMetadata,
                $oldAlt,
                $oldFileName,
                $oldManagedHash,
            );
            $remainingFiles = self::deleteStagedMediaFiles($newPath, $newMetadata);
            $message = $restored
                ? 'Attachment replacement failed; the previous attachment state was restored and verified.'
                : 'Attachment replacement failed and rollback could not be fully restored or verified.';
            if ($remainingFiles !== []) {
                $message .= ' Staged-file cleanup was incomplete; remaining files: ' . implode(', ', $remainingFiles) . '.';
            }
            return [
                'status' => 'failed',
                'message' => $message,
                'attachment_id' => $attachmentId,
            ];
        }

        if ($oldPath !== '' && $oldPath !== $newPath) {
            self::deleteStagedMediaFiles($oldPath, $oldMetadata);
        }

        return ['status' => 'success', 'attachment_id' => $attachmentId, 'url' => wp_get_attachment_url($attachmentId)];
    }

    private static function restoreAttachmentDescriptiveMetadata(int $attachmentId, \WP_Post $oldPost, string $oldAlt): bool
    {
        $updated = wp_update_post([
            'ID' => $attachmentId,
            'post_mime_type' => $oldPost->post_mime_type,
            'post_title' => $oldPost->post_title,
            'post_excerpt' => $oldPost->post_excerpt,
            'post_content' => $oldPost->post_content,
        ], true);
        update_post_meta($attachmentId, '_wp_attachment_image_alt', $oldAlt);

        $savedPost = get_post($attachmentId);
        return !is_wp_error($updated)
            && $updated !== 0
            && $savedPost instanceof \WP_Post
            && $savedPost->post_mime_type === $oldPost->post_mime_type
            && $savedPost->post_title === $oldPost->post_title
            && $savedPost->post_excerpt === $oldPost->post_excerpt
            && $savedPost->post_content === $oldPost->post_content
            && (string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true) === $oldAlt;
    }

    private static function restoreMetaValue(int $objectId, string $key, mixed $value): void
    {
        if ($value === '' || $value === false || $value === null) {
            delete_post_meta($objectId, $key);
            return;
        }

        update_post_meta($objectId, $key, $value);
    }

    /**
     * Restore and verify all mutable state of an existing managed attachment.
     *
     * @param array<string,mixed>|false $oldMetadata
     */
    private static function restoreAttachmentState(
        int $attachmentId,
        string $oldPath,
        ?string $oldFileHash,
        \WP_Post $oldPost,
        array|false $oldMetadata,
        string $oldAlt,
        mixed $oldFileName,
        mixed $oldManagedHash,
    ): bool {
        if ($oldPath !== '') {
            update_attached_file($attachmentId, $oldPath);
        } else {
            delete_post_meta($attachmentId, '_wp_attached_file');
        }

        $postUpdate = wp_update_post([
            'ID' => $attachmentId,
            'post_mime_type' => $oldPost->post_mime_type,
            'post_title' => $oldPost->post_title,
            'post_excerpt' => $oldPost->post_excerpt,
            'post_content' => $oldPost->post_content,
        ], true);

        if (is_array($oldMetadata)) {
            wp_update_attachment_metadata($attachmentId, $oldMetadata);
        } else {
            delete_post_meta($attachmentId, '_wp_attachment_metadata');
        }

        update_post_meta($attachmentId, '_wp_attachment_image_alt', $oldAlt);
        self::restoreMetaValue($attachmentId, self::FILE_NAME_META, $oldFileName);
        self::restoreMetaValue($attachmentId, self::HASH_META, $oldManagedHash);

        $savedPost = get_post($attachmentId);
        $savedPath = get_attached_file($attachmentId);
        return !is_wp_error($postUpdate)
            && $postUpdate !== 0
            && $savedPost instanceof \WP_Post
            && $savedPost->post_type === 'attachment'
            && $savedPost->post_mime_type === $oldPost->post_mime_type
            && $savedPost->post_title === $oldPost->post_title
            && $savedPost->post_excerpt === $oldPost->post_excerpt
            && $savedPost->post_content === $oldPost->post_content
            && ($oldPath === '' ? !$savedPath : $savedPath === $oldPath)
            && ($oldPath === '' || ($oldFileHash !== null && is_file($oldPath) && hash_file('sha256', $oldPath) === $oldFileHash))
            && wp_get_attachment_metadata($attachmentId) === $oldMetadata
            && (string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true) === $oldAlt
            && get_post_meta($attachmentId, self::FILE_NAME_META, true) === ($oldFileName === false || $oldFileName === null ? '' : $oldFileName)
            && get_post_meta($attachmentId, self::HASH_META, true) === ($oldManagedHash === false || $oldManagedHash === null ? '' : $oldManagedHash);
    }

    /** @param array<string,mixed> $media */
    private static function expectedMediaHash(string $fileHash, array $media): string
    {
        return hash('sha256', wp_json_encode([
            'file' => $fileHash,
            'file_name' => $media['file_name'],
            'mime_type' => $media['mime_type'],
            'title' => sanitize_text_field($media['title'] ?? pathinfo($media['file_name'], PATHINFO_FILENAME)),
            'caption' => sanitize_text_field($media['caption'] ?? ''),
            'description' => sanitize_textarea_field($media['description'] ?? ''),
            'alt' => sanitize_text_field($media['alt'] ?? ''),
        ]));
    }

    private static function mediaManagedHash(int $attachmentId, string $fileHash): string
    {
        $post = get_post($attachmentId);
        if (!$post) {
            return '';
        }

        return hash('sha256', wp_json_encode([
            'file' => $fileHash,
            'file_name' => (string) get_post_meta($attachmentId, self::FILE_NAME_META, true),
            'mime_type' => $post->post_mime_type,
            'title' => $post->post_title,
            'caption' => $post->post_excerpt,
            'description' => $post->post_content,
            'alt' => (string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true),
        ]));
    }

    /**
     * Remove a staged original and any generated image sizes after a failed
     * create or replacement. The upload name is unique within the uploads
     * directory, so its basename prefix scopes cleanup to this staged file.
     *
     * @param array<string,mixed>|false|null $metadata
     */
    private static function deleteStagedMediaFiles(string $path, array|false|null $metadata = null): array
    {
        $directory = realpath(dirname($path));
        if ($directory === false || !is_dir($directory)) {
            self::logMediaCleanupDiagnostic('invalid_upload_directory', [
                'staged_path' => $path,
                'source_directory' => dirname($path),
                'canonical_directory' => $directory,
            ]);
            return [$path];
        }

        $baseName = pathinfo($path, PATHINFO_FILENAME);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        // Rebuild the primary path from the canonical upload directory. The
        // path returned by wp_handle_sideload() may contain mixed separators
        // on Windows and must not fail a string-equality directory check.
        $candidates = [$directory . DIRECTORY_SEPARATOR . basename($path)];

        foreach (['file', 'original_image'] as $metadataFileKey) {
            $metadataFile = $metadata[$metadataFileKey] ?? null;
            if (is_string($metadataFile) && $metadataFile !== '') {
                $candidates[] = $directory . DIRECTORY_SEPARATOR . basename($metadataFile);
            }
        }

        if (is_array($metadata['sizes'] ?? null)) {
            foreach ($metadata['sizes'] as $size) {
                if (is_string($size['file'] ?? null) && $size['file'] !== '') {
                    $candidates[] = $directory . DIRECTORY_SEPARATOR . basename($size['file']);
                }
            }
        }

        // Only discover derivatives belonging to this unique staged upload.
        if ($extension !== '') {
            $pattern = $directory . DIRECTORY_SEPARATOR . $baseName . '-*.' . $extension;
            $generatedNamePattern = '/^' . preg_quote($baseName, '/') . '-(?:[0-9]+x[0-9]+|scaled)\\.' . preg_quote($extension, '/') . '$/i';
            foreach (glob($pattern) ?: [] as $generatedPath) {
                if (preg_match($generatedNamePattern, basename($generatedPath)) === 1) {
                    $candidates[] = $generatedPath;
                }
            }
        }

        $candidates = array_values(array_unique($candidates));
        foreach ($candidates as $candidate) {
            // Every candidate is reconstructed from the canonical upload
            // directory plus a basename, so it cannot escape that directory.
            // Avoid strict realpath string comparisons: Windows may report
            // equivalent paths with different separators or casing.
            $candidate = $directory . DIRECTORY_SEPARATOR . basename($candidate);
            $before = [
                'path' => $candidate,
                'realpath' => realpath($candidate) ?: null,
                'is_link' => is_link($candidate),
                'is_file' => is_file($candidate),
                'is_writable' => is_writable($candidate),
            ];
            if ($before['is_link'] || !$before['is_file']) {
                self::logMediaCleanupDiagnostic('candidate_skipped', $before);
                continue;
            }

            // WordPress applies its wp_delete_file filter and performs a
            // suppressed unlink internally. Record whether the file remains.
            wp_delete_file($candidate);
            $existsAfterWordPressDelete = is_file($candidate);
            $fallbackResult = null;
            $fallbackWarning = null;

            if ($existsAfterWordPressDelete) {
                set_error_handler(static function (int $severity, string $message) use (&$fallbackWarning): bool {
                    $fallbackWarning = $message;
                    return true;
                });
                try {
                    $fallbackResult = unlink($candidate);
                } catch (\\Throwable $exception) {
                    $fallbackWarning = $exception->getMessage();
                } finally {
                    restore_error_handler();
                }
            }

            self::logMediaCleanupDiagnostic('candidate_cleanup_result', $before + [
                'exists_after_wp_delete_file' => $existsAfterWordPressDelete,
                'fallback_unlink_result' => $fallbackResult,
                'fallback_unlink_warning' => $fallbackWarning,
                'exists_after_cleanup' => is_file($candidate),
                'directory_writable' => is_writable($directory),
            ]);
        }

        return array_values(array_filter($candidates, static fn (string $candidate): bool => is_file($candidate)));
    }

    /** @param array<string,mixed> $context */
    private static function logMediaCleanupDiagnostic(string $event, array $context): void
    {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }

        error_log('[Templix Media Cleanup] ' . wp_json_encode([
            'event' => $event,
            'context' => $context,
        ]));
    }

    /** @param array<string,mixed> $media */
    private static function updateMediaMetadata(int $attachmentId, array $media): bool
    {
        $title = sanitize_text_field($media['title'] ?? pathinfo($media['file_name'], PATHINFO_FILENAME));
        $caption = sanitize_text_field($media['caption'] ?? '');
        $description = sanitize_textarea_field($media['description'] ?? '');
        $alt = sanitize_text_field($media['alt'] ?? '');

        $updated = wp_update_post([
            'ID' => $attachmentId,
            'post_title' => $title,
            'post_excerpt' => $caption,
            'post_content' => $description,
        ], true);
        if (is_wp_error($updated) || $updated === 0) {
            return false;
        }

        update_post_meta($attachmentId, '_wp_attachment_image_alt', $alt);
        $post = get_post($attachmentId);

        return $post instanceof \WP_Post
            && $post->post_title === $title
            && $post->post_excerpt === $caption
            && $post->post_content === $description
            && (string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true) === $alt;
    }

    /** @param array<string,mixed> $page
     *  @return array<string,mixed>
     */
    private static function upsertPage(string $projectId, array $page, string $content): array
    {
        $identity = $page['id'];
        $postId = self::findManagedObject('page', $projectId, $identity);
        $template = $page['template'] ?? '';
        $expected = [
            'post_type' => 'page',
            'post_title' => $page['title'],
            'post_content' => $content,
            'post_name' => sanitize_title($page['slug']),
            'post_status' => self::mapPageStatus($page['status']),
        ];
        if ($postId) {
            $post = get_post($postId);
            if (!$post) {
                return ['status' => 'failed', 'message' => 'Managed page could not be loaded.'];
            }
            $currentTemplate = (string) get_post_meta($postId, '_wp_page_template', true);
            if (
                $post->post_title === $expected['post_title']
                && $post->post_content === $expected['post_content']
                && $post->post_name === $expected['post_name']
                && $post->post_status === $expected['post_status']
                && $currentTemplate === $template
            ) {
                return ['status' => 'skipped', 'post_id' => $postId];
            }
            $expected['ID'] = $postId;
        }

        $savedId = wp_insert_post($expected, true);
        if (is_wp_error($savedId) || !is_int($savedId) || $savedId < 1) {
            return [
                'status' => 'failed',
                'message' => is_wp_error($savedId) ? $savedId->get_error_message() : 'WordPress did not return a valid Page ID.',
            ];
        }

        if (!$postId) {
            $identitySaved = add_post_meta($savedId, self::IDENTITY_META, $identity, true);
            $projectSaved = add_post_meta($savedId, self::PROJECT_META, $projectId, true);
            $ownershipVerified = $identitySaved !== false
                && $projectSaved !== false
                && get_post_meta($savedId, self::IDENTITY_META, true) === $identity
                && get_post_meta($savedId, self::PROJECT_META, true) === $projectId;

            if (!$ownershipVerified) {
                $deleted = wp_delete_post($savedId, true);
                return [
                    'status' => 'failed',
                    'message' => $deleted
                        ? 'The new Page ownership metadata could not be persisted; the incomplete Page was removed.'
                        : 'The new Page ownership metadata could not be persisted and cleanup of the incomplete Page failed.',
                    'post_id' => $savedId,
                ];
            }
        }

        return ['status' => 'success', 'post_id' => $savedId];
    }

    /**
     * Delete only objects carrying this project's ownership metadata.
     * The query is scoped by post type and project ID in the current blog.
     *
     * @param list<string> $desiredIdentities
     * @param array<string,mixed> $report
     */
    private static function deleteStaleManagedObjects(string $postType, string $projectId, array $desiredIdentities, array &$report): void
    {
        $desired = array_fill_keys($desiredIdentities, true);
        $managedIds = get_posts([
            'post_type' => $postType,
            'post_status' => 'any',
            'numberposts' => -1,
            'fields' => 'ids',
            'meta_query' => [
                'relation' => 'AND',
                ['key' => self::PROJECT_META, 'value' => $projectId],
            ],
        ]);

        foreach ($managedIds as $managedId) {
            $managedId = (int) $managedId;
            $identity = get_post_meta($managedId, self::IDENTITY_META, true);
            if (!is_string($identity) || $identity === '' || isset($desired[$identity])) {
                continue;
            }

            $deleted = $postType === 'attachment'
                ? wp_delete_attachment($managedId, true)
                : wp_delete_post($managedId, true);

            if ($deleted === false || $deleted === null) {
                self::record($report, 'delete_' . $postType, $identity, [
                    'status' => 'failed',
                    'message' => sprintf('Unable to delete stale managed %s (ID %d).', $postType, $managedId),
                    'native_id' => $managedId,
                ]);
                continue;
            }

            self::record($report, 'delete_' . $postType, $identity, [
                'status' => 'success',
                'native_id' => $managedId,
            ]);
        }
    }

    private static function mapPageStatus(string $status): string
    {
        return match ($status) {
            'published' => 'publish',
            'draft', 'unpublished' => 'draft',
            default => 'draft',
        };
    }

    private static function pageHash(\WP_Post $post, string $template): string
    {
        return hash('sha256', wp_json_encode([
            'post_title' => $post->post_title,
            'post_content' => $post->post_content,
            'post_name' => $post->post_name,
            'post_status' => $post->post_status,
            'post_parent' => (int) $post->post_parent,
            'template' => $template,
        ]));
    }

    private static function findManagedObject(string $type, string $projectId, string $identity): int
    {
        $objects = get_posts([
            'post_type' => $type,
            'post_status' => 'any',
            'numberposts' => 1,
            'fields' => 'ids',
            'meta_query' => [
                'relation' => 'AND',
                ['key' => self::IDENTITY_META, 'value' => $identity],
                ['key' => self::PROJECT_META, 'value' => $projectId],
            ],
        ]);
        return isset($objects[0]) ? (int) $objects[0] : 0;
    }

    /** @return string|WP_Error */
    private static function resolveMediaReferences(string $content, array $mediaUrls): string|WP_Error
    {
        $missingIdentity = null;
        $resolved = preg_replace_callback('/\\{\\{media:([a-zA-Z0-9._:-]{1,191})\\}\\}/', static function (array $matches) use ($mediaUrls, &$missingIdentity): string {
            if (!isset($mediaUrls[$matches[1]])) {
                $missingIdentity = $matches[1];
                return $matches[0];
            }
            return esc_url_raw($mediaUrls[$matches[1]]);
        }, $content);

        if ($missingIdentity !== null) {
            return new WP_Error('templix_media_reference_missing', sprintf('Media identity "%s" is missing or failed to synchronize.', $missingIdentity));
        }

        return $resolved ?? new WP_Error('templix_media_reference', 'Unable to resolve media references.');
    }

    /** @param array<string,mixed> $report
     *  @param array<string,mixed> $result
     */
    private static function record(array &$report, string $type, string $identity, array $result): void
    {
        $status = $result['status'] ?? 'failed';
        if ($status === 'success') {
            $report['succeeded']++;
        } elseif ($status === 'skipped') {
            $report['skipped']++;
        } elseif ($status === 'conflict') {
            $report['conflicts']++;
        } else {
            $report['failed']++;
        }
        $report['operations'][] = ['type' => $type, 'identity' => $identity] + $result;
    }
}

add_action('plugins_loaded', [DevelopmentContentSync::class, 'register']);
