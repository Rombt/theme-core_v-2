<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageId;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackageDiscovery;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackageLoader;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;

final class ProvisioningConfigurationPackageLoaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'provisioning-package-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testLoadsDefinitionsAgainstReferencedContentPackage(): void
    {
        $package = $this->createPackage([
            'home' => ['content_object' => 'home', 'slug' => 'home', 'status' => 'published'],
            'about' => ['content_object' => 'about', 'slug' => 'about', 'status' => 'draft'],
        ]);

        $loaded = $this->createLoader()->load($package, $this->contentPackage([
            new ContentObject('home', 'page', ['title' => 'Home'], ['parent' => null]),
            new ContentObject('about', 'page', ['title' => 'About'], ['parent' => 'home']),
        ]));

        self::assertSame('sample-provisioning', $loaded->id()->value());
        self::assertSame('sample-content', $loaded->contentPackageId()->value());
        self::assertSame('about', $loaded->definitions()->pages()['about']['content_object']);
    }

    public function testRejectsContentPackageMismatch(): void
    {
        $package = $this->createPackage([
            'home' => ['content_object' => 'home', 'slug' => 'home', 'status' => 'published'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('references Content Configuration Package');

        $this->createLoader()->load($package, $this->contentPackage([], 'another-content'));
    }

    public function testRejectsPageDeclarationThatReferencesNonPageObject(): void
    {
        $package = $this->createPackage([
            'home' => ['content_object' => 'home', 'slug' => 'home', 'status' => 'published'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('expected "page"');

        $this->createLoader()->load($package, $this->contentPackage([
            new ContentObject('home', 'post', ['title' => 'Home'], []),
        ]));
    }

    public function testRequiresParentPageToBeProvisioned(): void
    {
        $package = $this->createPackage([
            'child' => ['content_object' => 'child', 'slug' => 'child', 'status' => 'published'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('without a Provisioning page declaration');

        $this->createLoader()->load($package, $this->contentPackage([
            new ContentObject('child', 'page', ['title' => 'Child'], ['parent' => 'parent']),
            new ContentObject('parent', 'page', ['title' => 'Parent'], ['parent' => null]),
        ]));
    }

    public function testRejectsDuplicateSlugWithinSameParent(): void
    {
        $package = $this->createPackage([
            'first' => ['content_object' => 'first', 'slug' => 'same', 'status' => 'published'],
            'second' => ['content_object' => 'second', 'slug' => 'same', 'status' => 'draft'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate page slug');

        $this->createLoader()->load($package, $this->contentPackage([
            new ContentObject('first', 'page', ['title' => 'First'], ['parent' => null]),
            new ContentObject('second', 'page', ['title' => 'Second'], ['parent' => null]),
        ]));
    }

    public function testRejectsSlugThatIsNotASingleUrlPathSegment(): void
    {
        $package = $this->createPackage([
            'home' => ['content_object' => 'home', 'slug' => 'two words', 'status' => 'published'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has an invalid slug');

        $this->createLoader()->load($package, $this->contentPackage([
            new ContentObject('home', 'page', ['title' => 'Home'], ['parent' => null]),
        ]));
    }

    private function createLoader(): ProvisioningConfigurationPackageLoader
    {
        return new ProvisioningConfigurationPackageLoader(
            (new ProvisioningConfigurationDomainRegistryFactory())->create(),
        );
    }

    /** @param list<ContentObject> $objects */
    private function contentPackage(array $objects, string $id = 'sample-content'): ContentConfigurationPackage
    {
        return new ContentConfigurationPackage(
            new ContentPackageId($id),
            $this->root,
            [],
            new DomainCollection([
                new ConfigurationDomain(
                    new DomainId('content-model'),
                    new ContentModelConfiguration([
                        'page' => [
                            'relationships' => [
                                'parent' => ['target_type' => 'page'],
                            ],
                        ],
                    ]),
                ),
            ]),
            new ContentObjectCollection($objects),
        );
    }

    /** @param array<string, array{content_object: string, slug: string, status: string}> $pages */
    private function createPackage(array $pages): \Rombt\ThemeCore\Provisioning\Configuration\DiscoveredProvisioningConfigurationPackage
    {
        $path = $this->root . DIRECTORY_SEPARATOR . 'sample-provisioning';
        mkdir($path);
        mkdir($path . DIRECTORY_SEPARATOR . 'domains');

        $configuration = [
            'id' => 'sample-provisioning',
            'format_version' => 1,
            'content_package' => 'sample-content',
            'domains' => ['provisioning-definitions' => 'domains/definitions.php'],
        ];
        file_put_contents($path . DIRECTORY_SEPARATOR . 'package.php', '<?php return ' . var_export($configuration, true) . ';');
        file_put_contents(
            $path . DIRECTORY_SEPARATOR . 'domains' . DIRECTORY_SEPARATOR . 'definitions.php',
            '<?php return ' . var_export(['pages' => $pages], true) . ';',
        );

        return iterator_to_array((new ProvisioningConfigurationPackageDiscovery())->discover($this->root))[0];
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}
