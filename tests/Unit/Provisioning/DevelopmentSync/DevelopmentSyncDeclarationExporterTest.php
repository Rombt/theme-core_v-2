<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning\DevelopmentSync;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageId;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningDefinitionsConfiguration;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningPackageId;
use Rombt\ThemeCore\Provisioning\DevelopmentSync\DevelopmentSyncDeclaration;
use Rombt\ThemeCore\Provisioning\DevelopmentSync\DevelopmentSyncDeclarationExporter;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;

final class DevelopmentSyncDeclarationExporterTest extends TestCase
{
    private string $contentPackagePath;

    protected function setUp(): void
    {
        $this->contentPackagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tc2-sync-exporter-' . bin2hex(random_bytes(5));
        mkdir($this->contentPackagePath . '/resources/content', 0777, true);
        mkdir($this->contentPackagePath . '/resources/media', 0777, true);
        file_put_contents($this->contentPackagePath . '/resources/media/hero.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/h3sAAAAASUVORK5CYII='));
        file_put_contents($this->contentPackagePath . '/resources/content/home.html', '<h1>Home</h1>');
        file_put_contents($this->contentPackagePath . '/resources/content/about.html', '<p>About</p>');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->contentPackagePath . '/resources/content/*') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob($this->contentPackagePath . '/resources/media/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->contentPackagePath . '/resources/content');
        rmdir($this->contentPackagePath . '/resources/media');
        rmdir($this->contentPackagePath . '/resources');
        rmdir($this->contentPackagePath);
    }

    public function testExportsPagesAndResolvesParentIdentity(): void
    {
        $contentPackage = new ContentConfigurationPackage(
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-content'],
            new DomainCollection(),
            new ContentObjectCollection([
                new ContentObject('home', 'page', [
                    'title' => 'Home',
                    'content' => 'resources/content/home.html',
                ], []),
                new ContentObject('about', 'page', [
                    'title' => 'About',
                    'content' => 'resources/content/about.html',
                ], ['parent' => 'home']),
            ]),
        );

        $definitions = new ProvisioningDefinitionsConfiguration([
            'pages' => [
                'home-page' => [
                    'content_object' => 'home',
                    'slug' => 'home',
                    'status' => 'published',
                ],
                'about-page' => [
                    'content_object' => 'about',
                    'slug' => 'about',
                    'status' => 'draft',
                ],
            ],
        ]);
        $provisioningPackage = new ProvisioningConfigurationPackage(
            new ProvisioningPackageId('sample-site'),
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-site'],
            new DomainCollection([
                new ConfigurationDomain(new DomainId('provisioning-definitions'), $definitions),
            ]),
        );

        $declaration = (new DevelopmentSyncDeclarationExporter())->export(
            $contentPackage,
            $provisioningPackage,
            'sample-project',
            1,
            ['about' => 'page-templates/about.php'],
        );

        self::assertSame('sample-project', $declaration->projectId);
        self::assertSame(1, $declaration->blogId);
        self::assertCount(2, $declaration->pages);
        self::assertSame('<h1>Home</h1>', $declaration->pages[0]['content']);
        self::assertSame('home-page', $declaration->pages[1]['parent']);
        self::assertSame('page-templates/about.php', $declaration->pages[1]['template']);
        self::assertNull($declaration->pages[0]['template']);
        self::assertSame([], $declaration->media);
    }


    public function testExportsMediaObjectsAndValidatesPageReferences(): void
    {
        $contentPackage = new ContentConfigurationPackage(
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-content'],
            new DomainCollection(),
            new ContentObjectCollection([
                new ContentObject('about', 'page', [
                    'title' => 'About',
                    'content' => 'resources/content/about.html',
                ], []),
                new ContentObject('hero-image', 'media', [
                    'file' => 'resources/media/hero.png',
                    'mime_type' => 'image/png',
                    'alt' => 'Hero image',
                    'title' => 'Hero',
                ], []),
            ]),
        );
        file_put_contents($this->contentPackagePath . '/resources/content/about.html', '<img src="{{media:hero-image}}">');

        $definitions = new ProvisioningDefinitionsConfiguration([
            'pages' => [
                'about-page' => [
                    'content_object' => 'about',
                    'slug' => 'about',
                    'status' => 'draft',
                ],
            ],
        ]);
        $provisioningPackage = new ProvisioningConfigurationPackage(
            new ProvisioningPackageId('sample-site'),
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-site'],
            new DomainCollection([
                new ConfigurationDomain(new DomainId('provisioning-definitions'), $definitions),
            ]),
        );

        $declaration = (new DevelopmentSyncDeclarationExporter())->export(
            $contentPackage,
            $provisioningPackage,
            'sample-project',
            1,
        );

        self::assertCount(1, $declaration->media);
        self::assertSame('hero-image', $declaration->media[0]['id']);
        self::assertSame('image/png', $declaration->media[0]['mime_type']);
        self::assertSame('Hero image', $declaration->media[0]['alt']);
        self::assertSame(
            file_get_contents($this->contentPackagePath . '/resources/media/hero.png'),
            base64_decode($declaration->media[0]['content_base64'], true),
        );
        self::assertStringContainsString('{{media:hero-image}}', $declaration->pages[0]['content']);
        self::assertArrayHasKey('template', $declaration->pages[0]);
        self::assertNull($declaration->pages[0]['template']);
    }

    public function testRejectsUndeclaredMediaReference(): void
    {
        file_put_contents($this->contentPackagePath . '/resources/content/about.html', '<img src="{{media:missing-image}}">');
        $contentPackage = new ContentConfigurationPackage(
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-content'],
            new DomainCollection(),
            new ContentObjectCollection([
                new ContentObject('about', 'page', [
                    'title' => 'About',
                    'content' => 'resources/content/about.html',
                ], []),
            ]),
        );
        $definitions = new ProvisioningDefinitionsConfiguration([
            'pages' => [
                'about-page' => [
                    'content_object' => 'about',
                    'slug' => 'about',
                    'status' => 'draft',
                ],
            ],
        ]);
        $provisioningPackage = new ProvisioningConfigurationPackage(
            new ProvisioningPackageId('sample-site'),
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-site'],
            new DomainCollection([
                new ConfigurationDomain(new DomainId('provisioning-definitions'), $definitions),
            ]),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('references undeclared Media Content Object');
        (new DevelopmentSyncDeclarationExporter())->export($contentPackage, $provisioningPackage, 'sample-project', 1);
    }


    public function testRejectsMediaWhenDeclaredMimeTypeDoesNotMatchFileBytes(): void
    {
        $contentPackage = new ContentConfigurationPackage(
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-content'],
            new DomainCollection(),
            new ContentObjectCollection([
                new ContentObject('hero-image', 'media', [
                    'file' => 'resources/media/hero.png',
                    'file_name' => 'hero.jpg',
                    'mime_type' => 'image/jpeg',
                ], []),
            ]),
        );
        $definitions = new ProvisioningDefinitionsConfiguration(['pages' => []]);
        $provisioningPackage = new ProvisioningConfigurationPackage(
            new ProvisioningPackageId('sample-site'),
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-site'],
            new DomainCollection([
                new ConfigurationDomain(new DomainId('provisioning-definitions'), $definitions),
            ]),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('declares MIME type');
        (new DevelopmentSyncDeclarationExporter())->export($contentPackage, $provisioningPackage, 'sample-project', 1);
    }

    public function testRejectsMismatchedContentPackage(): void
    {
        $contentPackage = new ContentConfigurationPackage(
            new ContentPackageId('content-a'),
            $this->contentPackagePath,
            ['id' => 'content-a'],
            new DomainCollection(),
            new ContentObjectCollection(),
        );
        $definitions = new ProvisioningDefinitionsConfiguration(['pages' => []]);
        $provisioningPackage = new ProvisioningConfigurationPackage(
            new ProvisioningPackageId('sample-site'),
            new ContentPackageId('content-b'),
            $this->contentPackagePath,
            ['id' => 'sample-site'],
            new DomainCollection([
                new ConfigurationDomain(new DomainId('provisioning-definitions'), $definitions),
            ]),
        );

        $this->expectException(InvalidArgumentException::class);
        (new DevelopmentSyncDeclarationExporter())->export($contentPackage, $provisioningPackage, 'sample-project', 1);
    }

    public function testExportsMediaWhenAggregateSizeIsBelowLimit(): void
    {
        $declaration = $this->exportMediaWithSizes([
            5 * 1024 * 1024,
            4 * 1024 * 1024,
        ]);

        self::assertCount(2, $declaration->media);
        self::assertSame(9 * 1024 * 1024, $this->getDecodedMediaPayloadSize($declaration));
    }

    public function testAcceptsMediaWhenAggregateSizeEqualsLimit(): void
    {
        $declaration = $this->exportMediaWithSizes([
            5 * 1024 * 1024,
            5 * 1024 * 1024,
        ]);

        self::assertCount(2, $declaration->media);
        self::assertSame(DevelopmentSyncDeclaration::MAX_TOTAL_MEDIA_BYTES, $this->getDecodedMediaPayloadSize($declaration));
    }

    public function testRejectsMediaWhenAggregateSizeExceedsLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Media declaration exceeds the maximum total size');

        $this->exportMediaWithSizes([
            5 * 1024 * 1024,
            5 * 1024 * 1024,
            128,
        ]);
    }

    /**
     * @param list<int> $fileSizes
     */
    private function exportMediaWithSizes(array $fileSizes): DevelopmentSyncDeclaration
    {
        $objects = [];
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/h3sAAAAASUVORK5CYII=',
            true,
        );
        self::assertIsString($png);

        foreach ($fileSizes as $index => $fileSize) {
            self::assertGreaterThanOrEqual(strlen($png), $fileSize);
            $relativePath = sprintf('resources/media/aggregate-%d.png', $index);
            $path = $this->contentPackagePath . '/' . $relativePath;
            file_put_contents($path, $png . str_repeat("\0", $fileSize - strlen($png)));

            $objects[] = new ContentObject(
                sprintf('aggregate-media-%d', $index),
                'media',
                [
                    'file' => $relativePath,
                    'mime_type' => 'image/png',
                ],
                [],
            );
        }

        $contentPackage = new ContentConfigurationPackage(
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-content'],
            new DomainCollection(),
            new ContentObjectCollection($objects),
        );
        $definitions = new ProvisioningDefinitionsConfiguration(['pages' => []]);
        $provisioningPackage = new ProvisioningConfigurationPackage(
            new ProvisioningPackageId('sample-site'),
            new ContentPackageId('sample-content'),
            $this->contentPackagePath,
            ['id' => 'sample-site'],
            new DomainCollection([
                new ConfigurationDomain(new DomainId('provisioning-definitions'), $definitions),
            ]),
        );

        return (new DevelopmentSyncDeclarationExporter())->export(
            $contentPackage,
            $provisioningPackage,
            'sample-project',
            1,
        );
    }

    private function getDecodedMediaPayloadSize(DevelopmentSyncDeclaration $declaration): int
    {
        $totalBytes = 0;
        foreach ($declaration->media as $item) {
            $decoded = base64_decode($item['content_base64'], true);
            self::assertIsString($decoded);
            $totalBytes += strlen($decoded);
        }

        return $totalBytes;
    }
}
