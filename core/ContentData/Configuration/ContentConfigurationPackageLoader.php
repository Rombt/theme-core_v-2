<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

use InvalidArgumentException;
use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectValidator;
use Rombt\ThemeCore\ContentData\Objects\DemoContentLoader;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainRegistryInterface;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use RuntimeException;

final readonly class ContentConfigurationPackageLoader
{
    private DemoContentLoader $demoContentLoader;
    private ContentObjectValidator $contentObjectValidator;

    public function __construct(
        private DomainRegistryInterface $domains,
        private ContentConfigurationIntegrityValidator $integrityValidator,
        ?DemoContentLoader $demoContentLoader = null,
        ?ContentObjectValidator $contentObjectValidator = null,
        ?FieldTypeRegistry $fieldTypes = null,
    ) {
        $this->demoContentLoader = $demoContentLoader ?? new DemoContentLoader();
        $this->contentObjectValidator = $contentObjectValidator
            ?? new ContentObjectValidator($fieldTypes ?? FieldTypeRegistry::withBuiltIns());
    }

    public function load(
        DiscoveredContentConfigurationPackage $package,
        bool $strict = true,
    ): ContentConfigurationPackage {
        $domainFiles = $package->configuration()['domains'] ?? null;
        if (!is_array($domainFiles)) {
            throw new InvalidArgumentException('Content Configuration Package field [domains] must be an array.');
        }

        $root = realpath($package->path());
        if ($root === false) {
            throw new RuntimeException(sprintf('Content package directory "%s" cannot be resolved.', $package->path()));
        }

        $loaded = [];
        foreach ($domainFiles as $id => $relativeFile) {
            if (!is_string($id) || !is_string($relativeFile) || $relativeFile === '') {
                throw new InvalidArgumentException('Content package domain entries must map domain IDs to relative file paths.');
            }

            $registration = $this->domains->get(new DomainId($id));
            $file = realpath($root . DIRECTORY_SEPARATOR . $relativeFile);

            if (
                $file === false
                || !is_file($file)
                || !$this->isWithin($file, $root)
            ) {
                throw new RuntimeException(sprintf('Content package domain file "%s" is missing or outside the package directory.', $relativeFile));
            }

            $data = require $file;
            if (!is_array($data)) {
                throw new RuntimeException(sprintf('Content package domain "%s" must return an array.', $id));
            }

            $configurationClass = $registration->domainClass();
            $configuration = $configurationClass::fromArray($data);
            $domain = new ConfigurationDomain($registration->id(), $configuration);
            $registration->validator()->validate($domain);
            $loaded[] = $domain;
        }

        $collection = new DomainCollection($loaded);
        $this->integrityValidator->validate($collection);

        $model = $collection->get(new DomainId('content-model'))->configuration();
        if (!$model instanceof ContentModelConfiguration) {
            throw new InvalidArgumentException('The "content-model" domain has an invalid configuration type.');
        }

        $records = $this->demoContentLoader->load($root);
        $validation = $this->contentObjectValidator->validate($records, $model, $root, $strict);

        return new ContentConfigurationPackage(
            $package->id(),
            $package->path(),
            $package->configuration(),
            $collection,
            $validation->objects(),
            $validation->warnings(),
        );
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
