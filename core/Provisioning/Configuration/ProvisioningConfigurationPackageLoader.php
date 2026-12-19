<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

use InvalidArgumentException;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainRegistryInterface;
use RuntimeException;

final readonly class ProvisioningConfigurationPackageLoader
{
    public function __construct(private DomainRegistryInterface $domains)
    {
    }

    public function load(
        DiscoveredProvisioningConfigurationPackage $package,
        ContentConfigurationPackage $contentPackage,
    ): ProvisioningConfigurationPackage {
        $configuration = $package->configuration();
        $unknownKeys = array_diff(array_keys($configuration), ['id', 'format_version', 'content_package', 'domains']);
        if ($unknownKeys !== []) {
            throw new InvalidArgumentException(sprintf('Provisioning package contains unsupported key "%s".', (string) reset($unknownKeys)));
        }

        $formatVersion = $configuration['format_version'] ?? null;
        $contentPackageId = $configuration['content_package'] ?? null;
        $domainFiles = $configuration['domains'] ?? null;

        if ($formatVersion !== 1) {
            throw new InvalidArgumentException('Provisioning Configuration Package requires format_version = 1.');
        }
        if (!is_string($contentPackageId)) {
            throw new InvalidArgumentException('Provisioning Configuration Package requires content_package.');
        }
        if ($contentPackageId !== $contentPackage->id()->value()) {
            throw new InvalidArgumentException(sprintf(
                'Provisioning package references Content Configuration Package "%s"; "%s" was supplied.',
                $contentPackageId,
                $contentPackage->id()->value(),
            ));
        }
        if (!is_array($domainFiles)) {
            throw new InvalidArgumentException('Provisioning Configuration Package field [domains] must be an array.');
        }

        $root = realpath($package->path());
        if ($root === false) {
            throw new RuntimeException(sprintf('Provisioning package directory "%s" cannot be resolved.', $package->path()));
        }

        $loaded = [];
        foreach ($domainFiles as $id => $relativeFile) {
            if (!is_string($id) || !is_string($relativeFile) || $relativeFile === '') {
                throw new InvalidArgumentException('Provisioning package domain entries must map domain IDs to relative file paths.');
            }

            $registration = $this->domains->get(new DomainId($id));
            $file = realpath($root . DIRECTORY_SEPARATOR . $relativeFile);
            if ($file === false || !is_file($file) || !$this->isWithin($file, $root)) {
                throw new RuntimeException(sprintf(
                    'Provisioning package domain file "%s" is missing or outside the package directory.',
                    $relativeFile,
                ));
            }

            $data = require $file;
            if (!is_array($data)) {
                throw new RuntimeException(sprintf('Provisioning package domain "%s" must return an array.', $id));
            }

            $class = $registration->domainClass();
            $domain = new ConfigurationDomain($registration->id(), $class::fromArray($data));
            $registration->validator()->validate($domain);
            $loaded[] = $domain;
        }

        $domains = new DomainCollection($loaded);
        $definitionsId = new DomainId('provisioning-definitions');
        if (!$domains->has($definitionsId)) {
            throw new InvalidArgumentException('Provisioning Configuration Package must provide the "provisioning-definitions" domain.');
        }

        $definitions = $domains->get($definitionsId)->configuration();
        if (!$definitions instanceof ProvisioningDefinitionsConfiguration) {
            throw new InvalidArgumentException('The "provisioning-definitions" domain has an invalid configuration type.');
        }

        $this->validateReferences($definitions, $contentPackage);

        return new ProvisioningConfigurationPackage(
            $package->id(),
            $contentPackage->id(),
            $package->path(),
            $configuration,
            $domains,
        );
    }

    private function validateReferences(
        ProvisioningDefinitionsConfiguration $definitions,
        ContentConfigurationPackage $contentPackage,
    ): void {
        $declaredObjects = [];
        $slugScopes = [];

        foreach ($definitions->pages() as $pageId => $definition) {
            $objectId = $definition['content_object'];
            if (!$contentPackage->contentObjects()->has($objectId)) {
                throw new InvalidArgumentException(sprintf(
                    'Provisioning page "%s" references missing Content Object "%s".',
                    $pageId,
                    $objectId,
                ));
            }

            $object = $contentPackage->contentObjects()->get($objectId);
            if ($object->contentType() !== 'page') {
                throw new InvalidArgumentException(sprintf(
                    'Provisioning page "%s" references Content Object "%s" with Content Type "%s"; expected "page".',
                    $pageId,
                    $objectId,
                    $object->contentType(),
                ));
            }

            $declaredObjects[$objectId] = $pageId;
        }

        $model = $contentPackage->domains()->get(new DomainId('content-model'))->configuration();
        if (!$model instanceof ContentModelConfiguration) {
            throw new InvalidArgumentException('Content Configuration Package has an invalid Content Model domain.');
        }

        $pageType = $model->contentTypes()['page'] ?? [];
        $pageRelationships = is_array($pageType['relationships'] ?? null)
            ? $pageType['relationships']
            : [];

        foreach ($definitions->pages() as $pageId => $definition) {
            $object = $contentPackage->contentObjects()->get($definition['content_object']);
            foreach ($pageRelationships as $relationshipId => $relationshipDefinition) {
                if (!is_array($relationshipDefinition) || ($relationshipDefinition['target_type'] ?? null) !== 'page') {
                    continue;
                }

                $value = $object->relationships()[$relationshipId] ?? null;
                $references = is_array($value) ? $value : (is_string($value) ? [$value] : []);
                foreach ($references as $reference) {
                    if (!is_string($reference) || !isset($declaredObjects[$reference])) {
                        throw new InvalidArgumentException(sprintf(
                            'Provisioning page "%s" Relationship "%s" references page Content Object "%s" without a Provisioning page declaration.',
                            $pageId,
                            (string) $relationshipId,
                            $reference,
                        ));
                    }
                }
            }

            $parentId = $object->relationships()['parent'] ?? null;
            $scope = is_string($parentId) ? $parentId : '';
            $slug = $definition['slug'];
            if (isset($slugScopes[$scope][$slug])) {
                throw new InvalidArgumentException(sprintf(
                    'Duplicate page slug "%s" under the same parent in Provisioning pages "%s" and "%s".',
                    $slug,
                    $slugScopes[$scope][$slug],
                    $pageId,
                ));
            }
            $slugScopes[$scope][$slug] = $pageId;
        }
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');

        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }
}
