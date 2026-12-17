<?php

declare(strict_types=1);

namespace Tests\Unit\ContentData;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationIntegrityValidator;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageDiscovery;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageLoader;
use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use RuntimeException;

final class ContentConfigurationPackageLoaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'content-package-loader-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testLoadsAndValidatesContentModelDomain(): void
    {
        $package = $this->createPackage([
            'content-model' => 'domains/content-model.php',
        ]);

        $loader = $this->createLoader();
        $loaded = $loader->load($package);

        self::assertSame('sample-content', $loaded->id()->value());
        self::assertTrue($loaded->domains()->has(new DomainId('content-model')));
    }

    public function testRejectsDomainFileOutsidePackageDirectory(): void
    {
        $package = $this->createPackage([
            'content-model' => '../outside.php',
        ]);

        file_put_contents($this->root . DIRECTORY_SEPARATOR . 'outside.php', "<?php return [];");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('missing or outside the package directory');

        $this->createLoader()->load($package);
    }

    public function testRequiresContentModelDomain(): void
    {
        $package = $this->createPackage([]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must provide the "content-model" domain');

        $this->createLoader()->load($package);
    }

    private function createLoader(): ContentConfigurationPackageLoader
    {
        $registry = (new ContentConfigurationDomainRegistryFactory(new FieldTypeRegistry()))->create();

        return new ContentConfigurationPackageLoader(
            $registry,
            new ContentConfigurationIntegrityValidator(),
        );
    }

    /** @param array<string, string> $domains */
    private function createPackage(array $domains): \Rombt\ThemeCore\ContentData\Configuration\DiscoveredContentConfigurationPackage
    {
        $packagePath = $this->root . DIRECTORY_SEPARATOR . 'sample';
        mkdir($packagePath);
        mkdir($packagePath . DIRECTORY_SEPARATOR . 'domains');

        $configuration = var_export(['id' => 'sample-content', 'domains' => $domains], true);
        file_put_contents($packagePath . DIRECTORY_SEPARATOR . 'package.php', "<?php return {$configuration};");

        if (isset($domains['content-model']) && !str_starts_with($domains['content-model'], '..' . DIRECTORY_SEPARATOR)) {
            file_put_contents(
                $packagePath . DIRECTORY_SEPARATOR . $domains['content-model'],
                "<?php return ['content_types' => [], 'relationships' => []];",
            );
        }

        $packages = iterator_to_array((new ContentConfigurationPackageDiscovery())->discover($this->root));

        return $packages[0];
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
