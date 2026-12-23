<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\DevelopmentSync;

use InvalidArgumentException;
use JsonException;

/**
 * Versioned, CMS-neutral transport declaration for development content sync.
 *
 * WordPress-specific identifiers and native fields deliberately do not belong
 * in Content Data. The WordPress adapter interprets this transport contract.
 */
final readonly class DevelopmentSyncDeclaration
{
    public const FORMAT_VERSION = 1;
    public const MAX_MEDIA_FILE_BYTES = 5 * 1024 * 1024;
    public const MAX_TOTAL_MEDIA_BYTES = 10 * 1024 * 1024;

    /**
     * @param list<array{
     *   id:string,title:string,content:string,slug:string,status:string,
     *   parent?:string|null,template:string|null
     * }> $pages
     * @param list<array{
     *   id:string,file_name:string,mime_type:string,content_base64:string,
     *   title?:string,alt?:string,caption?:string,description?:string
     * }> $media
     */
    private function __construct(
        public string $projectId,
        public int $blogId,
        public array $pages,
        public array $media,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        if (($data['format_version'] ?? null) !== self::FORMAT_VERSION) {
            throw new InvalidArgumentException('Development Sync requires format_version = 1.');
        }

        $projectId = $data['project_id'] ?? null;
        $blogId = $data['blog_id'] ?? null;
        $pages = $data['pages'] ?? [];
        $media = $data['media'] ?? [];

        if (!is_string($projectId) || !preg_match('/^[a-zA-Z0-9._-]{1,128}$/', $projectId)) {
            throw new InvalidArgumentException('Development Sync project_id must be a non-empty stable identifier.');
        }
        if (!is_int($blogId) || $blogId < 1) {
            throw new InvalidArgumentException('Development Sync blog_id must be a positive integer.');
        }
        if (!is_array($pages) || !array_is_list($pages)) {
            throw new InvalidArgumentException('Development Sync pages must be a list.');
        }
        if (!is_array($media) || !array_is_list($media)) {
            throw new InvalidArgumentException('Development Sync media must be a list.');
        }

        self::validatePages($pages);
        self::validateMedia($media);

        return new self($projectId, $blogId, $pages, $media);
    }

    /**
     * @return array{
     *   format_version:int,project_id:string,blog_id:int,
     *   pages:list<array<string,mixed>>,media:list<array<string,mixed>>
     * }
     */
    public function toArray(): array
    {
        return [
            'format_version' => self::FORMAT_VERSION,
            'project_id' => $this->projectId,
            'blog_id' => $this->blogId,
            'pages' => $this->pages,
            'media' => $this->media,
        ];
    }

    public function toJson(): string
    {
        try {
            return json_encode(
                $this->toArray(),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Unable to encode Development Sync declaration.', previous: $exception);
        }
    }

    /**
     * @param list<mixed> $pages
     */
    private static function validatePages(array $pages): void
    {
        $identities = [];
        foreach ($pages as $index => $page) {
            if (!is_array($page)) {
                throw new InvalidArgumentException(sprintf('pages[%d] must be an object.', $index));
            }

            foreach (['id', 'title', 'content', 'slug', 'status'] as $field) {
                if (!isset($page[$field]) || !is_string($page[$field])) {
                    throw new InvalidArgumentException(sprintf('pages[%d].%s must be a string.', $index, $field));
                }
            }

            self::validateIdentity($page['id'], sprintf('pages[%d].id', $index), $identities);
            if ($page['slug'] === '' || !in_array($page['status'], ['published', 'draft', 'unpublished'], true)) {
                throw new InvalidArgumentException(sprintf('pages[%d] has an invalid slug or status.', $index));
            }
            if (array_key_exists('parent', $page) && $page['parent'] !== null && !is_string($page['parent'])) {
                throw new InvalidArgumentException(sprintf('pages[%d].parent must be a string or null.', $index));
            }
            if (!array_key_exists('template', $page)) {
                throw new InvalidArgumentException(sprintf('pages[%d].template is required; use null when no custom template is assigned.', $index));
            }
            if ($page['template'] !== null && !is_string($page['template'])) {
                throw new InvalidArgumentException(sprintf('pages[%d].template must be a string or null.', $index));
            }
        }
    }

    /**
     * @param list<mixed> $media
     */
    private static function validateMedia(array $media): void
    {
        $identities = [];
        $totalBytes = 0;
        foreach ($media as $index => $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException(sprintf('media[%d] must be an object.', $index));
            }
            foreach (['id', 'file_name', 'mime_type', 'content_base64'] as $field) {
                if (!isset($item[$field]) || !is_string($item[$field])) {
                    throw new InvalidArgumentException(sprintf('media[%d].%s must be a string.', $index, $field));
                }
            }
            self::validateIdentity($item['id'], sprintf('media[%d].id', $index), $identities);
            if (
                $item['file_name'] === ''
                || trim($item['file_name']) !== $item['file_name']
                || str_contains($item['file_name'], '/')
                || str_contains($item['file_name'], '\\')
                || in_array($item['file_name'], ['.', '..'], true)
                || str_ends_with($item['file_name'], '.')
                || str_ends_with($item['file_name'], ' ')
                || preg_match('/[<>:"\/\\\\|?*\x00-\x1f\x7f]/', $item['file_name']) === 1
                || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $item['file_name']) === 1
                || $item['content_base64'] === ''
            ) {
                throw new InvalidArgumentException(sprintf('media[%d] has an invalid file name or empty content.', $index));
            }
            $decoded = base64_decode($item['content_base64'], true);
            if ($decoded === false || $decoded === '' || base64_encode($decoded) !== $item['content_base64']) {
                throw new InvalidArgumentException(sprintf('media[%d].content_base64 must contain canonical, non-empty base64 data.', $index));
            }
            $decodedBytes = strlen($decoded);
            if ($decodedBytes > self::MAX_MEDIA_FILE_BYTES) {
                throw new InvalidArgumentException(sprintf('media[%d] exceeds the maximum file size of %d bytes.', $index, self::MAX_MEDIA_FILE_BYTES));
            }
            $totalBytes += $decodedBytes;
            if ($totalBytes > self::MAX_TOTAL_MEDIA_BYTES) {
                throw new InvalidArgumentException(sprintf('Media declaration exceeds the maximum total size of %d bytes.', self::MAX_TOTAL_MEDIA_BYTES));
            }
            $extension = strtolower(pathinfo($item['file_name'], PATHINFO_EXTENSION));
            $extensionsByMime = [
                'image/jpeg' => ['jpg', 'jpeg'],
                'image/png' => ['png'],
                'image/gif' => ['gif'],
                'image/webp' => ['webp'],
            ];
            if (!in_array($extension, $extensionsByMime[$item['mime_type']] ?? [], true)) {
                throw new InvalidArgumentException(sprintf('media[%d].file_name extension does not match mime_type.', $index));
            }
            if (!in_array($item['mime_type'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                throw new InvalidArgumentException(sprintf('media[%d].mime_type is not supported.', $index));
            }
            foreach (['title', 'alt', 'caption', 'description'] as $optional) {
                if (array_key_exists($optional, $item) && !is_string($item[$optional])) {
                    throw new InvalidArgumentException(sprintf('media[%d].%s must be a string.', $index, $optional));
                }
            }
        }
    }

    /** @param array<string, bool> $seen */
    private static function validateIdentity(string $identity, string $field, array &$seen): void
    {
        if (!preg_match('/^[a-zA-Z0-9._:-]{1,191}$/', $identity)) {
            throw new InvalidArgumentException(sprintf('%s is not a valid stable identity.', $field));
        }
        if (isset($seen[$identity])) {
            throw new InvalidArgumentException(sprintf('Duplicate stable identity "%s".', $identity));
        }
        $seen[$identity] = true;
    }
}
