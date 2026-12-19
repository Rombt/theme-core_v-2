<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution\\Platform\\WordPress;

use Rombt\\ThemeCore\\Provisioning\\Execution\\Contracts\\ProvisioningPageExecutorInterface;
use Rombt\\ThemeCore\\Provisioning\\Execution\\ProvisioningPageOperation;
use RuntimeException;

final readonly class WordPressProvisioningPageExecutor implements ProvisioningPageExecutorInterface
{
    private const string IDENTITY_META_KEY = '_theme_core_provisioning_identity';

    public function platformId(): string
    {
        return 'wordpress';
    }

    public function upsert(ProvisioningPageOperation $operation, ?string $nativeId): string
    {
        $this->assertWordPressRuntime();

        $identity = $operation->identity();
        $existingId = $nativeId === null ? $this->findByIdentity($identity) : (int) $nativeId;

        if ($existingId !== null) {
            $post = get_post($existingId);
            if ($post === null || $post === false) {
                // The stored mapping is stale. Reconcile by the stable marker before creating.
                $existingId = $this->findByIdentity($identity);
            } elseif ((string) get_post_meta($existingId, self::IDENTITY_META_KEY, true) !== $identity) {
                throw new RuntimeException(sprintf('WordPress object "%s" is not owned by Provisioning identity "%s".', $nativeId, $identity));
            }
        }

        $status = match ($operation->status) {
            'published' => 'publish',
            'draft', 'unpublished' => 'draft',
            default => throw new RuntimeException(sprintf('Unsupported Provisioning status "%s" for WordPress.', $operation->status)),
        };

        $arguments = [
            'post_type' => 'page',
            'post_status' => $status,
            'post_name' => $operation->slug,
            'post_title' => $operation->title,
            'post_content' => $operation->content,
            'post_parent' => $operation->parentNativeId === null ? 0 : (int) $operation->parentNativeId,
        ];

        if ($existingId === null) {
            $arguments['meta_input'] = [self::IDENTITY_META_KEY => $identity];
            $result = wp_insert_post($arguments, true);
        } else {
            $arguments['ID'] = $existingId;
            $result = wp_update_post($arguments, true);
            if (!is_wp_error($result)) {
                update_post_meta((int) $result, self::IDENTITY_META_KEY, $identity);
            }
        }

        if (is_wp_error($result)) {
            throw new RuntimeException(sprintf('WordPress page operation failed: %s', $result->get_error_message()));
        }

        $id = (int) $result;
        if ($id <= 0) {
            throw new RuntimeException('WordPress did not return a valid page identifier.');
        }

        return (string) $id;
    }

    private function findByIdentity(string $identity): ?int
    {
        $matches = get_posts([
            'post_type' => 'page',
            'post_status' => 'any',
            'numberposts' => 2,
            'fields' => 'ids',
            'meta_key' => self::IDENTITY_META_KEY,
            'meta_value' => $identity,
            'suppress_filters' => true,
        ]);

        if (count($matches) > 1) {
            throw new RuntimeException(sprintf('Multiple WordPress pages share Provisioning identity "%s".', $identity));
        }

        return $matches === [] ? null : (int) $matches[0];
    }

    private function assertWordPressRuntime(): void
    {
        foreach (['wp_insert_post', 'wp_update_post', 'get_post', 'get_post_meta', 'update_post_meta', 'get_posts', 'is_wp_error'] as $function) {
            if (!function_exists($function)) {
                throw new RuntimeException('WordPress Provisioning Executor requires a bootstrapped WordPress runtime.');
            }
        }
    }
}
