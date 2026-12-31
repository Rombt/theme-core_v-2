<?php

declare(strict_types=1);

namespace Tests\\Unit\\ComponentLibrary;

use PHPUnit\\Framework\\TestCase;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryCatalog;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryDescriptor;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewContext;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewExecutionAdapter;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewRequest;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewResourceResolver;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewService;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryRegistry;
use Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryRegistration;
use Rombt\\ThemeCore\\ComponentLibrary\\ResourceReference;
use Rombt\\ThemeCore\\Composition\\Contracts\\ServiceComposerInterface;
use Rombt\\ThemeCore\\ThemeConfiguration\\Contracts\\PackageRegistryInterface;
use Rombt\\ThemeCore\\ThemeConfiguration\\Contracts\\ThemePackageInterface;
use Rombt\\ThemeCore\\ThemeConfiguration\\PackageId;
use Rombt\\ThemeCore\\ThemeConfiguration\\ThemePackageRegistration;

final class ComponentLibraryPreviewServiceTest extends TestCase
{
    private string $root;
    private ComponentLibraryRegistration $library;
    private ComponentLibraryPreviewService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/theme-core-preview-service-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/library/headers/main', 0777, true);
        file_put_contents($this->root . '/library/headers/main/preview.php', '<?php echo "preview";');
        file_put_contents($this->root . '/library/headers/main/style.css', 'body { margin: 0; }');

        $descriptor = ComponentLibraryDescriptor::fromArray([
            'contract_version' => '2.0',
            'id' => 'headers',
            'name' => 'Headers',
            'status' => 'ready',
            'categories' => [['id' => 'headers', 'name' => 'Headers']],
            'blocks' => [[
                'id' => 'main',
                'name' => 'Main header',
                'status' => 'ready',
                'category_id' => 'headers',
                'resources' => ['headers/main/preview.php', 'headers/main/style.css'],
            ]],
        ]);
        $this->library = new ComponentLibraryRegistration(
            new PackageId('fixture'),
            $descriptor,
            $this->root . '/library',
        );

        $package = $this->createStub(ThemePackageInterface::class);
        $package->method('id')->willReturn(new PackageId('fixture'));
        $package->method('path')->willReturn($this->root);
        $package->method('configuration')->willReturn([]);
        $packageRegistration = new ThemePackageRegistration($package);

        $packages = $this->createStub(PackageRegistryInterface::class);
        $packages->method('get')->willReturn($packageRegistration);

        $adapter = new class implements ComponentLibraryPreviewExecutionAdapter {
            public function render(ComponentLibraryPreviewContext $context): string
            {
                return '<main>' . $context->block->id->value . '</main>';
            }
        };
        $services = $this->createStub(ServiceComposerInterface::class);
        $services->method('get')->willReturn($adapter);

        $this->service = new ComponentLibraryPreviewService(
            new ComponentLibraryRegistry([$this->library]),
            $packages,
            $services,
            new ComponentLibraryPreviewResourceResolver(),
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
        parent::tearDown();
    }

    public function testRenderResolvesRegisteredBlockAndPassesOnlyResolvedContextToAdapter(): void
    {
        $result = $this->service->render(new ComponentLibraryPreviewRequest('fixture', 'headers', 'main'));

        self::assertSame('<main>main</main>', $result->html);
    }

    public function testReadResourceReturnsOnlyDeclaredLibraryResourceContent(): void
    {
        $result = $this->service->readResource(
            new ComponentLibraryPreviewRequest('fixture', 'headers', 'main'),
            'headers/main/style.css',
        );

        self::assertSame('body { margin: 0; }', $result->content);
        self::assertStringStartsWith('text/css', $result->mimeType);
    }

    public function testReadResourceRejectsUndeclaredResource(): void
    {
        $this->expectException(\\Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryPreviewException::class);

        $this->service->readResource(
            new ComponentLibraryPreviewRequest('fixture', 'headers', 'main'),
            'headers/main/not-declared.css',
        );
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
