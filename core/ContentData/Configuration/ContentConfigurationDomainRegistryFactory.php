<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistration;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistry;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsValidator;

final readonly class ContentConfigurationDomainRegistryFactory
{
    private FieldTypeRegistry $fieldTypes;

    public function __construct(?FieldTypeRegistry $fieldTypes = null)
    {
        $this->fieldTypes = $fieldTypes ?? FieldTypeRegistry::withBuiltIns();
    }

    public function create(): DomainRegistry
    {
        return new DomainRegistry([
            'content-model' => new DomainRegistration(
                new DomainId('content-model'),
                ContentModelConfiguration::class,
                new ContentModelValidator($this->fieldTypes),
            ),
            'platform-extensions' => new DomainRegistration(
                new DomainId('platform-extensions'),
                PlatformExtensionsConfiguration::class,
                new PlatformExtensionsValidator(),
            ),
        ]);
    }
}
