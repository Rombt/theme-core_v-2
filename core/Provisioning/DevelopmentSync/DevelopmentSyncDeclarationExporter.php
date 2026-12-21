<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\DevelopmentSync;

use InvalidArgumentException;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\FormattedContentResourceResolver;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage;
use RuntimeException;

/**
 * Exports the currently supported page declarations for development sync.
 *
 * The exporter is deliberately outside the Compiler Pipeline and performs no
 * CMS operations. Media remains an empty desired-state collection until the
 * Content Configuration Package has an explicit, validated media model.
 */
final readonly class DevelopmentSyncDeclarationExporter
{
    public function __construct(
        private FormattedContentResourceResolver $resourceResolver = new FormattedContentResourceResolver(),
    ) {
    }

    public function export(
        ContentConfigurationPackage $contentPackage,
        ProvisioningConfigurationPackage $provisioningPackage,
        string $projectId,
        int $blogId,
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
            );
        }

        return DevelopmentSyncDeclaration::fromArray([
            'format_version' => DevelopmentSyncDeclaration::FORMAT_VERSION,
            'project_id' => $projectId,
            'blog_id' => $blogId,
            'pages' => $pages,
            'media' => [],
        ]);
    }

    /**
     * @param array{content_object:string,slug:string,status:string} $definition
     * @param array<string, string> $pageIdByObjectId
     * @return array{id:string,title:string,content:string,slug:string,status:string,parent?:string}
     */
    private function exportPage(
        string $pageId,
        array $definition,
        ContentObject $object,
        array $pageIdByObjectId,
        string $contentPackagePath,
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
