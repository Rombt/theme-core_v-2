<?php

declare(strict_types=1);

namespace Tests\Unit\ComponentLibrary;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryLoader;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;

final class ComponentLibraryLoaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/tc-library-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/config/component-libraries/general', 0777, true);
        file_put_contents($this->root . '/config/component-libraries/general/library.php', $this->descriptor('general'));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testLoadsDeclaredLibraryIntoTypedRegistry(): void
    {
        $registry = (new ComponentLibraryLoader())->load($this->package([
            ['id' => 'general', 'path' => 'config/component-libraries/general/library.php'],
        ]), new DomainCollection());

        self::assertCount(1, $registry->all());
        self::assertSame('general', $registry->all()[0]->descriptor->id->value);
        self::assertSame('test-package/general', $registry->all()[0]->identity());
        self::assertSame([], $registry->diagnostics());
    }

    public function testAcceptsPackageWithoutLibraryDeclarations(): void
    {
        $registry = (new ComponentLibraryLoader())->load($this->package([]), new DomainCollection());
        self::assertSame([], $registry->all());
        self::assertSame([], $registry->diagnostics());
    }

    public function testRejectsDuplicateLibraryDeclarationsWithoutRegisteringEither(): void
    {
        $declaration = ['id' => 'general', 'path' => 'config/component-libraries/general/library.php'];
        $registry = (new ComponentLibraryLoader())->load($this->package([$declaration, $declaration]), new DomainCollection());
        self::assertSame([], $registry->all());
        self::assertCount(2, $registry->diagnostics());
    }

    public function testReportsTraversalAndContinuesLoadingOtherLibraries(): void
    {
        mkdir($this->root . '/config/component-libraries/marketing', 0777, true);
        file_put_contents(
            $this->root . '/config/component-libraries/marketing/library.php',
            $this->descriptor('marketing'),
        );
        $registry = (new ComponentLibraryLoader())->load($this->package([
            ['id' => 'unsafe', 'path' => '../outside.php'],
            ['id' => 'marketing', 'path' => 'config/component-libraries/marketing/library.php'],
        ]), new DomainCollection());

        self::assertCount(1, $registry->all());
        self::assertSame('marketing', $registry->all()[0]->descriptor->id->value);
        self::assertCount(1, $registry->diagnostics());
        self::assertSame('component_library_registration_failed', $registry->diagnostics()[0]->code);
        self::assertSame('test-package', $registry->diagnostics()[0]->packageId);
        self::assertSame('unsafe', $registry->diagnostics()[0]->libraryId);
        self::assertStringContainsString('unsafe segment', $registry->diagnostics()[0]->message);
    }

    public function testReportsDescriptorIdThatDoesNotMatchDeclaration(): void
    {
        $this->writeDescriptor($this->descriptor('other'));
        $registry = (new ComponentLibraryLoader())->load($this->package([
            ['id' => 'general', 'path' => 'config/component-libraries/general/library.php'],
        ]), new DomainCollection());

        self::assertSame([], $registry->all());
        self::assertCount(1, $registry->diagnostics());
        self::assertStringContainsString('does not match descriptor ID', $registry->diagnostics()[0]->message);
    }

    public function testLoadsLegacyBlockWithoutPortableManifest(): void
    {
        $libraryRoot = $this->root . '/config/component-libraries/general';
        mkdir($libraryRoot . '/layout/legacy-header', 0777, true);

        file_put_contents($libraryRoot . '/library.php', <<<'PHP'
<?php
return [
    'contract_version' => '2.0',
    'id' => 'general',
    'name' => 'General',
    'status' => 'ready',
    'categories' => [['id' => 'layout', 'name' => 'Layout']],
    'blocks' => [[
        'id' => 'legacy-header',
        'name' => 'Legacy header',
        'status' => 'ready',
        'category_id' => 'layout',
    ]],
];
PHP
        );

        $registry = (new ComponentLibraryLoader())->load($this->package([
            ['id' => 'general', 'path' => 'config/component-libraries/general/library.php'],
        ]), new DomainCollection());

        self::assertSame([], $registry->diagnostics());
        self::assertCount(1, $registry->all());
        self::assertNull($registry->all()[0]->descriptor->blocks[0]->portableDefinition);
    }

    public function testLoadsOptionalPortableBlockManifestIntoCatalogDescriptor(): void
    {
        $libraryRoot = $this->root . '/config/component-libraries/general';
        mkdir($libraryRoot . '/layout/header-classic/resources/headers/classic', 0777, true);

        file_put_contents($libraryRoot . '/library.php', <<<'PHP'
<?php
return [
    'contract_version' => '2.0',
    'id' => 'general',
    'name' => 'General',
    'status' => 'ready',
    'categories' => [['id' => 'layout', 'name' => 'Layout']],
    'blocks' => [[
        'id' => 'header-classic',
        'name' => 'Classic header',
        'status' => 'ready',
        'category_id' => 'layout',
    ]],
];
PHP
        );

        file_put_contents($libraryRoot . '/layout/header-classic/block.php', <<<'PHP'
<?php
return [
    'contract_version' => '1.0',
    'id' => 'header-classic',
    'root' => ['type' => 'composition', 'id' => 'header'],
    'resource_map' => ['headers/classic' => 'resources/headers/classic'],
    'nodes' => [],
    'compositions' => [
        'header' => [
            'type' => 'header',
            'resource' => 'headers/classic',
            'children' => [],
        ],
    ],
    'dependencies' => [],
];
PHP
        );

        $registry = (new ComponentLibraryLoader())->load($this->package([
            ['id' => 'general', 'path' => 'config/component-libraries/general/library.php'],
        ]), new DomainCollection());

        self::assertSame([], $registry->diagnostics());
        self::assertCount(1, $registry->all());
        $block = $registry->all()[0]->descriptor->blocks[0];
        self::assertNotNull($block->portableDefinition);
        self::assertSame('header-classic', $block->portableDefinition->id->value);
        self::assertSame('headers/classic', $block->portableDefinition->resourceMap
            ? array_key_first($block->portableDefinition->resources)
            : null);
    }

    private function package(array $declarations): ThemePackageInterface
    {
        return new class($this->root, $declarations) implements ThemePackageInterface {
            public function __construct(private string $root, private array $declarations) {}
            public function id(): PackageId { return new PackageId('test-package'); }
            public function path(): string { return $this->root; }
            public function configuration(): array { return ['component_libraries' => $this->declarations]; }
        };
    }

    private function descriptor(string $id): string
    {
        return "<?php\nreturn ['contract_version' => '2.0', 'id' => '" . $id . "', 'name' => 'General', 'status' => 'ready'];\n";
    }

    private function writeDescriptor(string $contents): void
    {
        file_put_contents($this->root . '/config/component-libraries/general/library.php', $contents);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') { continue; }
            $child = $path . DIRECTORY_SEPARATOR . $item;
            is_dir($child) ? $this->removeDirectory($child) : unlink($child);
        }
        rmdir($path);
    }
}
