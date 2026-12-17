<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration\Domains\PlatformExtensions;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationIntegrityValidator;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsValidator;

final class PlatformExtensionsValidatorTest extends TestCase
{
    public function testAcceptsPlatformExtensionsReferencingExistingModelElements(): void
    {
        $model = new ContentModelConfiguration([
            'page' => [
                'fields' => ['title' => ['type' => 'string']],
                'relationships' => [
                    'parent' => ['source_type' => 'page', 'target_type' => 'page', 'cardinality' => 'many-to-one'],
                ],
            ],
        ]);
        $extensions = new PlatformExtensionsConfiguration([
            'wordpress' => [
                'content_types' => ['page' => ['native_type' => 'page']],
                'fields' => ['page' => ['title' => ['native_name' => 'post_title']]],
                'relationships' => ['page.parent' => ['native_relation' => 'hierarchical']],
            ],
        ]);

        $domains = new DomainCollection([
            new ConfigurationDomain(new DomainId('content-model'), $model),
            new ConfigurationDomain(new DomainId('platform-extensions'), $extensions),
        ]);

        (new PlatformExtensionsValidator())->validate($domains->get(new DomainId('platform-extensions')));
        (new ContentConfigurationIntegrityValidator())->validate($domains);

        self::assertTrue(true);
    }

    public function testRejectsUnknownTopLevelConfigurationKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown Platform Extensions key "unexpected".');

        PlatformExtensionsConfiguration::fromArray([
            'platforms' => [],
            'unexpected' => [],
        ]);
    }

    public function testRejectsUnknownPlatformExtensionSection(): void
    {
        $domain = new ConfigurationDomain(
            new DomainId('platform-extensions'),
            new PlatformExtensionsConfiguration([
                'wordpress' => ['unsupported' => []],
            ]),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('contains unsupported section "unsupported"');

        (new PlatformExtensionsValidator())->validate($domain);
    }

    public function testRejectsReferenceToUnknownContentType(): void
    {
        $domains = new DomainCollection([
            new ConfigurationDomain(
                new DomainId('content-model'),
                new ContentModelConfiguration([]),
            ),
            new ConfigurationDomain(
                new DomainId('platform-extensions'),
                new PlatformExtensionsConfiguration([
                    'wordpress' => ['content_types' => ['page' => []]],
                ]),
            ),
        ]);

        $this->expectException(InvalidArgumentException::class);
        (new ContentConfigurationIntegrityValidator())->validate($domains);
    }
}
