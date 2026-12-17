<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsConfiguration;

final readonly class ContentConfigurationIntegrityValidator
{
    public function validate(DomainCollection $domains): void
    {
        $modelId = new DomainId('content-model');
        $extensionsId = new DomainId('platform-extensions');

        if (!$domains->has($modelId)) {
            throw new InvalidArgumentException('Content Configuration Package must provide the "content-model" domain.');
        }

        $model = $domains->get($modelId)->configuration();
        if (!$model instanceof ContentModelConfiguration) {
            throw new InvalidArgumentException('The "content-model" domain has an invalid configuration type.');
        }

        if (!$domains->has($extensionsId)) {
            return;
        }

        $extensions = $domains->get($extensionsId)->configuration();
        if (!$extensions instanceof PlatformExtensionsConfiguration) {
            throw new InvalidArgumentException('The "platform-extensions" domain has an invalid configuration type.');
        }

        foreach ($extensions->platforms() as $platformId => $platform) {
            foreach (($platform['content_types'] ?? []) as $typeId => $_) {
                if (!isset($model->contentTypes()[$typeId])) {
                    throw new InvalidArgumentException(sprintf('Platform "%s" extension references unknown Content Type "%s".', $platformId, $typeId));
                }
            }

            foreach (($platform['fields'] ?? []) as $typeId => $fields) {
                if (!isset($model->contentTypes()[$typeId])) {
                    throw new InvalidArgumentException(sprintf('Platform "%s" extension references unknown Content Type "%s".', $platformId, $typeId));
                }

                $modelFields = $model->contentTypes()[$typeId]['fields'] ?? [];
                foreach ($fields as $fieldId => $_) {
                    if (!isset($modelFields[$fieldId])) {
                        throw new InvalidArgumentException(sprintf('Platform "%s" extension references unknown Field "%s.%s".', $platformId, $typeId, $fieldId));
                    }
                }
            }

            foreach (($platform['relationships'] ?? []) as $relationshipId => $_) {
                if (!isset($model->relationships()[$relationshipId])) {
                    throw new InvalidArgumentException(sprintf('Platform "%s" extension references unknown Relationship "%s".', $platformId, $relationshipId));
                }
            }
        }
    }
}
