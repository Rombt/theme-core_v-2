<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\WordPress;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageId;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPlatformMappingsThemeConcept;
use Rombt\ThemeCore\Platform\WordPress\DemoImport\WordPressDemoContentPackageGenerator;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningDefinitionsConfiguration;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningPackageId;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeIR\Domains\Assets\Asset;
use Rombt\ThemeCore\ThemeIR\Domains\Assets\AssetCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Assets\AssetIr;
use Rombt\ThemeCore\ThemeIR\Domains\Assets\Resource;
use Rombt\ThemeCore\ThemeIR\Domains\Assets\ResourceFile;
use Rombt\ThemeCore\ThemeIR\Domains\Assets\ValueObjects\AssetType;
use Rombt\ThemeCore\ThemeIR\ThemeIR;
use Rombt\ThemeCore\ThemeIR\IrId;

final class WordPressDemoContentPackageGeneratorTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tc2-demo-package-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/content/resources/content', 0777, true);
        mkdir($this->root . '/content/resources/media', 0777, true);
        file_put_contents($this->root . '/content/resources/media/hero.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/h3sAAAAASUVORK5CYII='));
        mkdir($this->root . '/theme/resources/assets/image/index/classic', 0777, true);

        file_put_contents(
            $this->root . '/content/resources/content/home.html',
            '<section><img src="resources/assets/image/index/classic/test.jpg" alt="Test"><img src="{{media:hero-image}}" alt="Managed hero"></section>',
        );
        file_put_contents(
            $this->root . '/theme/resources/assets/image/index/classic/test.jpg',
            'test image bytes',
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testResolvesThemeAssetAndGeneratesOCDIIntegration(): void
    {
        $contentId = new ContentPackageId('fixture-content');
        $contentPackage = new ContentConfigurationPackage(
            $contentId,
            $this->root . '/content',
            [],
            new DomainCollection(),
            new ContentObjectCollection([
                new ContentObject(
                    'home',
                    'page',
                    ['title' => 'Home', 'content' => 'resources/content/home.html'],
                    [],
                ),
                new ContentObject(
                    'hero-image',
                    'media',
                    [
                        'file' => 'resources/media/hero.png',
                        'file_name' => 'hero.png',
                        'mime_type' => 'image/png',
                        'title' => 'Managed Hero',
                        'alt' => 'Managed hero image',
                        'caption' => 'Hero caption',
                        'description' => 'Hero description',
                    ],
                    [],
                ),
            ]),
        );

        $definitions = ProvisioningDefinitionsConfiguration::fromArray([
            'front_page' => 'home',
            'pages' => [
                'home' => [
                    'content_object' => 'home',
                    'slug' => 'home',
                    'status' => 'published',
                ],
            ],
        ]);
        $provisioningPackage = new ProvisioningConfigurationPackage(
            new ProvisioningPackageId('fixture-site'),
            $contentId,
            $this->root . '/provisioning',
            ['id' => 'fixture-site', 'content_package' => 'fixture-content'],
            new DomainCollection([
                new ConfigurationDomain(new DomainId('provisioning-definitions'), $definitions),
            ]),
        );

        $asset = new Asset(
            'fixture-image',
            'Fixture Image',
            AssetType::Image,
            new Resource('assets/image/index', [
                new ResourceFile('test.jpg', 'assets/images/test.jpg'),
            ]),
            '',
            [],
            [],
            null,
        );
        $themeIr = new ThemeIR();
        $themeIr->add(new AssetIr(new IrId('assets'), new AssetCollection([$asset])));
        $themeIr->add(new ContentPlatformMappingsThemeConcept(['home' => 'page.php']));

        $package = (new WordPressDemoContentPackageGenerator())->generate(
            $contentPackage,
            $provisioningPackage,
            $themeIr,
            'fixture-theme-package',
            $this->root . '/theme/resources',
            'resources',
            'classic',
            'Fixture Theme',
            'fixture-theme',
            [
                'name' => 'Fixture Demo',
                'menu' => [
                    'name' => 'Primary',
                    'location' => 'header_nav',
                    'items' => ['home'],
                ],
            ],
        );

        self::assertStringContainsString('<wp:post_type>attachment</wp:post_type>', $package['xml']);
        self::assertStringContainsString('__THEME_CORE_THEME_ASSET_BASE_URL__/assets/images/test.jpg', $package['xml']);
        self::assertStringContainsString('wp-image-2001', $package['xml']);
        self::assertStringContainsString('__THEME_CORE_THEME_ASSET_BASE_URL__/ocdi/media/hero-image/hero.png', $package['xml']);
        self::assertStringContainsString('Managed hero image', $package['xml']);
        self::assertStringContainsString('Hero caption', $package['xml']);
        self::assertStringContainsString('Hero description', $package['xml']);
        self::assertCount(1, $package['media_files']);
        self::assertSame('ocdi/media/hero-image/hero.png', $package['media_files'][0]['path']);
        self::assertSame(file_get_contents($this->root . '/content/resources/media/hero.png'), $package['media_files'][0]['content']);
        self::assertStringContainsString('page_on_front', $package['integration']);
        self::assertStringContainsString('ocdi/import_files', $package['integration']);
        self::assertStringContainsString('ocdi/importer_options', $package['integration']);
        self::assertStringContainsString("default_author", $package['integration']);
        self::assertStringContainsString('ocdi/after_import', $package['integration']);
        self::assertStringContainsString('header_nav', $package['integration']);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $entryPath = $path . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($entryPath)) {
                $this->removeDirectory($entryPath);
            } else {
                unlink($entryPath);
            }
        }

        rmdir($path);
    }
}
