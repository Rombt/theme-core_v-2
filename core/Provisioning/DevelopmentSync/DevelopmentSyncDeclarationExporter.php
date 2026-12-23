<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\DevelopmentSync;

use InvalidArgumentException;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\FormattedContentResourceResolver;
use Rombt\ThemeCore\ContentData\Objects\MediaResourceResolver;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage;
use RuntimeException;

/**
 * Exports the currently supported Page and Media declarations for development sync.
 *
 * The exporter is deliberately outside the Compiler Pipeline and performs no
 * CMS operations. Media Objects use the universal Content Object model with
 * Content Type "media" and package-relative source files.
 */
final readonly class DevelopmentSyncDeclarationExporter
{
    public function __construct(
        private FormattedContentResourceResolver $resourceResolver = new FormattedContentResourceResolver(),
        private MediaResourceResolver $mediaResolver = new MediaResourceResolver(),
    ) {
    }

    public function export(
        ContentConfigurationPackage $contentPackage,
        ProvisioningConfigurationPackage $provisioningPackage,
        string $projectId,
        int $blogId,
        array $pageTemplateByObjectId = [],
    ): DevelopmentSyncDeclaration {
        if ($provisioningPackage->contentPackageId()->value() !== $contentPackage->id()->value()) {
            throw new InvalidArgumentException(sprintf(
                'Provisioning package expects Content Configuration Package "%s"; "%s" was supplied.',
                $provisioningPackage->contentPackageId()->value(),
                $contentPackage->id()->value(),
            ));
        }

        $definitions = $provisioningPackage->definitions();
        $pageIdByObjectId = [];
        foreach ($definitions->pages() as $pageId => $definition) {
            $objectId = $definition['content_object'];
            if (isset($pageIdByObjectId[$objectId])) {
                throw new InvalidArgumentException(sprintf(
                    'Content Object "%s" is assigned to more than one Provisioning page.',
                    $objectId,
                ));
            }
            $pageIdByObjectId[$objectId] = $pageId;
        }

        $pages = [];
        foreach ($definitions->pages() as $pageId => $definition) {
            $object = $contentPackage->contentObjects()->get($definition['content_object']);
            $pages[] = $this->exportPage(
                $pageId,
                $definition,
                $object,
                $pageIdByObjectId,
                $contentPackage->path(),
                $pageTemplateByObjectId,
            );
        }

        $media = $this->exportMedia($contentPackage);
        $this->assertMediaReferences($pages, $media);

        return DevelopmentSyncDeclaration::fromArray([
            'format_version' => DevelopmentSyncDeclaration::FORMAT_VERSION,
            'project_id' => $projectId,
            'blog_id' => $blogId,
            'pages' => $pages,
            'media' => $media,
        ]);
    }


    /**
     * @return list<array{id:string,file_name:string,mime_type:string,content_base64:string,title?:string,alt?:string,caption?:string,description?:string}>
     */
    private function exportMedia(ContentConfigurationPackage $contentPackage): array
    {
        $media = [];
        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $totalBytes = 0;

        foreach ($contentPackage->contentObjects()->all() as $object) {
            if ($object->contentType() !== 'media') {
                continue;
            }

            $fields = $object->fields();
            $file = $fields['file'] ?? null;
            $declaredMimeType = $fields['mime_type'] ?? null;
            if (!is_string($file) || $file === '' || !is_string($declaredMimeType) || $declaredMimeType === '') {
                throw new InvalidArgumentException(sprintf(
                    'Media Content Object "%s" must provide string fields "file" and "mime_type".',
                    $object->objectId(),
                ));
            }

            $resolvedPath = $this->mediaResolver->resolve($contentPackage->path(), $file);
            $fileSize = filesize($resolvedPath);
            if ($fileSize === false || $fileSize < 1) {
                throw new RuntimeException(sprintf('Media file for Content Object "%s" is empty or cannot be measured.', $object->objectId()));
            }
            if ($fileSize > DevelopmentSyncDeclaration::MAX_MEDIA_FILE_BYTES) {
                throw new InvalidArgumentException(sprintf('Media Content Object "%s" exceeds the maximum file size of %d bytes.', $object->objectId(), DevelopmentSyncDeclaration::MAX_MEDIA_FILE_BYTES));
            }

            $totalBytes += $fileSize;
            if ($totalBytes > DevelopmentSyncDeclaration::MAX_TOTAL_MEDIA_BYTES) {
                throw new InvalidArgumentException(sprintf('Media declaration exceeds the maximum total size of %d bytes.', DevelopmentSyncDeclaration::MAX_TOTAL_MEDIA_BYTES));
            }

            $bytes = file_get_contents($resolvedPath);
            if ($bytes === false || $bytes === '' || strlen($bytes) !== $fileSize) {
                throw new RuntimeException(sprintf('Unable to read a stable, complete media file for Content Object "%s".', $object->objectId()));
            }

            $detectedMimeType = $fileInfo->buffer($bytes);
            if (!is_string($detectedMimeType) || $detectedMimeType !== $declaredMimeType) {
                throw new InvalidArgumentException(sprintf(
                    'Media Content Object "%s" declares MIME type "%s", but its file is "%s".',
                    $object->objectId(),
                    $declaredMimeType,
                    is_string($detectedMimeType) ? $detectedMimeType : 'unknown',
                ));
            }

            $fileName = $fields['file_name'] ?? basename($file);
            if (
                !is_string($fileName)
                || trim($fileName) === ''
                || $fileName !== trim($fileName)
                || str_contains($fileName, '/')
                || str_contains($fileName, '\\')
                || in_array($fileName, ['.', '..'], true)
                || str_ends_with($fileName, '.')
                || str_ends_with($fileName, ' ')
                || preg_match('/[<>:"\/\\\\|?*\x00-\x1f\x7f]/', $fileName) === 1
                || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $fileName) === 1
            ) {
                throw new InvalidArgumentException(sprintf('Media Content Object "%s" has an invalid file_name.', $object->objectId()));
            }

            $item = [
                'id' => $object->objectId(),
                'file_name' => $fileName,
                'mime_type' => $declaredMimeType,
                'content_base64' => base64_encode($bytes),
            ];
            foreach (['title', 'alt', 'caption', 'description'] as $metadataField) {
                if (array_key_exists($metadataField, $fields)) {
                    if (!is_string($fields[$metadataField])) {
                        throw new InvalidArgumentException(sprintf(
                            'Media Content Object "%s" field "%s" must be a string.',
                            $object->objectId(),
                            $metadataField,
                        ));
                    }
                    $item[$metadataField] = $fields[$metadataField];
                }
            }

            $media[] = $item;
        }

        usort($media, static fn (array $left, array $right): int => strcmp($left['id'], $right['id']));

        return $media;
    }

    /**
     * @param list<array<string,mixed>> $pages
     * @param list<array<string,mixed>> $media
     */
    private function assertMediaReferences(array $pages, array $media): void
    {
        $mediaIds = array_fill_keys(array_column($media, 'id'), true);
        foreach ($pages as $page) {
            preg_match_all('/\{\{media:([a-zA-Z0-9._:-]{1,191})\}\}/', $page['content'], $matches);
            foreach ($matches[1] as $mediaId) {
                if (!isset($mediaIds[$mediaId])) {
                    throw new InvalidArgumentException(sprintf(
                        'Page "%s" references undeclared Media Content Object "%s".',
                        $page['id'],
                        $mediaId,
                    ));
                }
            }
        }
    }

    /**
     * @param array{content_object:string,slug:string,status:string} $definition
     * @param array<string, string> $pageIdByObjectId
     * @param array<string, string|null> $pageTemplateByObjectId
     * @return array{id:string,title:string,content:string,slug:string,status:string,parent?:string,template:string|null}
     */
    private function exportPage(
        string $pageId,
        array $definition,
        ContentObject $object,
        array $pageIdByObjectId,
        string $contentPackagePath,
        array $pageTemplateByObjectId,
    ): array {
        $fields = $object->fields();
        $title = $fields['title'] ?? null;
        $contentPath = $fields['content'] ?? null;

        if (!is_string($title)) {
            throw new InvalidArgumentException(sprintf(
                'Content Object "%s" must provide a string title.',
                $object->objectId(),
            ));
        }
        if (!is_string($contentPath) || $contentPath === '') {
            throw new InvalidArgumentException(sprintf(
                'Content Object "%s" must provide a formatted_content resource path.',
                $object->objectId(),
            ));
        }

        $resolvedContentPath = $this->resourceResolver->resolve($contentPackagePath, $contentPath);
        if ($resolvedContentPath === null) {
            throw new RuntimeException(sprintf(
                'Formatted content resource "%s" for Content Object "%s" is unavailable.',
                $contentPath,
                $object->objectId(),
            ));
        }

        $content = file_get_contents($resolvedContentPath);
        if ($content === false) {
            throw new RuntimeException(sprintf(
                'Unable to read formatted content resource "%s".',
                $contentPath,
            ));
        }

        $page = [
            'id' => $pageId,
            'title' => $title,
            'content' => $content,
            'slug' => $definition['slug'],
            'status' => $definition['status'],
        ];

        // A complete desired-state declaration explicitly clears an unassigned template.
        $page['template'] = $pageTemplateByObjectId[$object->objectId()] ?? null;

        $parentObjectId = $object->relationships()['parent'] ?? null;
        if (is_string($parentObjectId)) {
            $parentPageId = $pageIdByObjectId[$parentObjectId] ?? null;
            if (!is_string($parentPageId)) {
                throw new InvalidArgumentException(sprintf(
                    'Parent Content Object "%s" for page "%s" has no Provisioning page declaration.',
                    $parentObjectId,
                    $pageId,
                ));
            }
            $page['parent'] = $parentPageId;
        }

        return $page;
    }
}
