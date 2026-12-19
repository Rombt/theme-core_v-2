<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution;

use Rombt\\ThemeCore\\ContentData\\Objects\\ContentObject;
use Rombt\\ThemeCore\\ContentData\\Objects\\FormattedContentResourceResolver;
use Rombt\\ThemeCore\\Provisioning\\Execution\\Contracts\\ProvisioningIdentityMapInterface;
use Rombt\\ThemeCore\\Provisioning\\Execution\\Contracts\\ProvisioningPageExecutorInterface;
use RuntimeException;
use Throwable;

final readonly class ProvisioningExecutionService
{
    public function __construct(
        private FormattedContentResourceResolver $resources = new FormattedContentResourceResolver(),
    ) {
    }

    public function execute(
        PreparedProvisioning $prepared,
        ProvisioningPageExecutorInterface $executor,
        ProvisioningIdentityMapInterface $identityMap,
    ): ProvisioningExecutionReport {
        $contentPackage = $prepared->contentPackage();
        $provisioningPackage = $prepared->provisioningPackage();
        $definitions = $provisioningPackage->definitions()->pages();
        $pageByObject = [];

        foreach ($definitions as $pageId => $definition) {
            $pageByObject[$definition['content_object']] = $pageId;
        }

        $orderedPageIds = $this->orderByParent($definitions, $contentPackage->contentObjects()->all(), $pageByObject);
        $nativeIds = [];
        $results = [];

        foreach ($orderedPageIds as $pageId) {
            $definition = $definitions[$pageId];
            $objectId = $definition['content_object'];

            try {
                $object = $contentPackage->contentObjects()->get($objectId);
                $parentObjectId = $object->relationships()['parent'] ?? null;
                $parentPageId = is_string($parentObjectId) ? ($pageByObject[$parentObjectId] ?? null) : null;
                $parentNativeId = $parentPageId === null ? null : ($nativeIds[$parentPageId] ?? null);

                if ($parentPageId !== null && $parentNativeId === null) {
                    throw new RuntimeException(sprintf('Parent Provisioning page "%s" was not successfully provisioned.', $parentPageId));
                }

                $fields = $object->fields();
                $title = $fields['title'] ?? null;
                $contentPath = $fields['content'] ?? null;

                if (!is_string($title)) {
                    throw new RuntimeException(sprintf('Content Object "%s" has no valid string title.', $objectId));
                }
                if (!is_string($contentPath)) {
                    throw new RuntimeException(sprintf('Content Object "%s" has no valid formatted_content resource path.', $objectId));
                }

                $resource = $this->resources->resolve($contentPackage->path(), $contentPath);
                if ($resource === null) {
                    throw new RuntimeException(sprintf('Formatted content resource "%s" for Content Object "%s" is unavailable.', $contentPath, $objectId));
                }

                $content = file_get_contents($resource);
                if ($content === false) {
                    throw new RuntimeException(sprintf('Formatted content resource "%s" could not be read.', $contentPath));
                }

                $nativeId = $identityMap->find(
                    $executor->platformId(),
                    $provisioningPackage->id()->value(),
                    $pageId,
                );

                $operation = new ProvisioningPageOperation(
                    $executor->platformId(),
                    $provisioningPackage->id()->value(),
                    $pageId,
                    $objectId,
                    $definition['slug'],
                    $definition['status'],
                    $title,
                    $content,
                    $parentNativeId,
                );

                $nativeId = $executor->upsert($operation, $nativeId);
                if ($nativeId === '') {
                    throw new RuntimeException('CMS Platform Executor returned an empty native identifier.');
                }

                $identityMap->store(
                    $executor->platformId(),
                    $provisioningPackage->id()->value(),
                    $pageId,
                    $nativeId,
                );

                $nativeIds[$pageId] = $nativeId;
                $results[] = [
                    'page_id' => $pageId,
                    'content_object_id' => $objectId,
                    'status' => 'succeeded',
                    'native_id' => $nativeId,
                ];
            } catch (Throwable $exception) {
                $results[] = [
                    'page_id' => $pageId,
                    'content_object_id' => $objectId,
                    'status' => 'failed',
                    'message' => $exception->getMessage(),
                ];
            }
        }

        $succeeded = count(array_filter($results, static fn (array $result): bool => $result['status'] === 'succeeded'));
        $failed = count($results) - $succeeded;
        $status = $failed === 0 ? 'completed' : ($succeeded === 0 ? 'failed' : 'completed_with_errors');

        return new ProvisioningExecutionReport($status, $results);
    }

    /**
     * @param array<string, array{content_object: string, slug: string, status: string}> $definitions
     * @param array<string, ContentObject> $objects
     * @param array<string, string> $pageByObject
     * @return list<string>
     */
    private function orderByParent(array $definitions, array $objects, array $pageByObject): array
    {
        $ordered = [];
        $visiting = [];
        $visited = [];

        $visit = function (string $pageId) use (&$visit, &$ordered, &$visiting, &$visited, $definitions, $objects, $pageByObject): void {
            if (isset($visited[$pageId])) {
                return;
            }
            if (isset($visiting[$pageId])) {
                throw new RuntimeException(sprintf('Provisioning page parent relationship contains a cycle at "%s".', $pageId));
            }

            $visiting[$pageId] = true;
            $objectId = $definitions[$pageId]['content_object'];
            $parentObjectId = $objects[$objectId]->relationships()['parent'] ?? null;
            if (is_string($parentObjectId) && isset($pageByObject[$parentObjectId])) {
                $visit($pageByObject[$parentObjectId]);
            }

            unset($visiting[$pageId]);
            $visited[$pageId] = true;
            $ordered[] = $pageId;
        };

        $pageIds = array_keys($definitions);
        sort($pageIds);
        foreach ($pageIds as $pageId) {
            $visit($pageId);
        }

        return $ordered;
    }
}
