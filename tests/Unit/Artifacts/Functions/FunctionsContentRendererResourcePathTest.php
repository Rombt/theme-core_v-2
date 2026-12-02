<?php

declare(strict_types=1);

namespace Tests\Unit\Artifacts\Functions;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContextBuilder;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Configuration\Configuration;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionDeclaration;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionDeclarationCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionRequirement;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionRequirementCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\Functions;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\Resource;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\ValueObjects\FunctionType;
use Rombt\ThemeCore\ThemeIR\IrId;
use Rombt\ThemeCore\Artifacts\Functions\BlockFunctionsContentRenderer;
use Rombt\ThemeCore\Artifacts\Functions\ClassicFunctionsContentRenderer;

final class FunctionsContentRendererResourcePathTest extends TestCase
{
    private string $packagePath;

    protected function setUp(): void
    {
        $this->packagePath = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'theme-core-functions-renderer-'
            . bin2hex(random_bytes(5));

        mkdir($this->packagePath . DIRECTORY_SEPARATOR . 'resources', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->packagePath);
    }

    public function testClassicRendererResolvesRelativeResourcePackageAgainstSelectedPackage(): void
    {
        $this->assertRendererResolvesResource(
            'classic',
            'resources',
            'helpers.classic.php',
            "<?php\nfunction lusoria_helpers() {}",
        );
    }

    public function testBlockRendererResolvesRelativeResourcePackageAgainstSelectedPackage(): void
    {
        $this->assertRendererResolvesResource(
            'block',
            'resources',
            'helpers.block.html',
            "<?php\nfunction lusoria_helpers() {}",
        );
    }

    public function testClassicRendererPreservesAbsoluteResourcePackage(): void
    {
        $resourceRoot = $this->packagePath . DIRECTORY_SEPARATOR . 'absolute-resources';
        $this->assertRendererResolvesResource(
            'classic',
            $resourceRoot,
            'helpers.classic.php',
            "<?php\nfunction lusoria_helpers() {}",
        );
    }

    public function testBlockRendererPreservesAbsoluteResourcePackage(): void
    {
        $resourceRoot = $this->packagePath . DIRECTORY_SEPARATOR . 'absolute-resources';
        $this->assertRendererResolvesResource(
            'block',
            $resourceRoot,
            'helpers.block.html',
            "<?php\nfunction lusoria_helpers() {}",
        );
    }

    public function testAssetFunctionRequirementsResolveFromAssetResourcePathForBothArchitectures(): void
    {
        foreach (['classic', 'block'] as $architecture) {
            $filename = $architecture === 'classic'
                ? 'function.classic.php'
                : 'function.block.html';
            $directory = $this->packagePath
                . DIRECTORY_SEPARATOR . 'resources'
                . DIRECTORY_SEPARATOR . 'assets'
                . DIRECTORY_SEPARATOR . 'custom'
                . DIRECTORY_SEPARATOR . 'theme'
                . DIRECTORY_SEPARATOR . $architecture;

            mkdir($directory, 0777, true);
            file_put_contents(
                $directory . DIRECTORY_SEPARATOR . $filename,
                "<?php\nfunction asset_requirement_loaded() {}",
            );

            $builder = new ApplicationContextBuilder();
            $builder->register(
                ApplicationContextKeys::CONFIGURATION,
                new Configuration(['theme' => ['resource_package' => 'resources']]),
            );
            $builder->register(
                ApplicationContextKeys::DIAGNOSTICS,
                new DiagnosticsService(new DiagnosticCollector(), new DiagnosticReportBuilder()),
            );

            $app = new Application();
            $app->setContext($builder->build());

            $renderer = $architecture === 'classic'
                ? new ClassicFunctionsContentRenderer($app, $this->packagePath)
                : new BlockFunctionsContentRenderer($app, $this->packagePath);

            $functions = new Functions(
                new IrId('functions'),
                new FunctionDeclarationCollection(),
                new FunctionRequirementCollection([
                    new FunctionRequirement(
                        new Resource('assets/custom/theme'),
                        30,
                    ),
                ]),
            );

            self::assertStringContainsString(
                'function asset_requirement_loaded()',
                $renderer->render($functions),
            );
            self::assertSame(
                [],
                $app->getContext()
                    ->get(ApplicationContextKeys::DIAGNOSTICS)
                    ->report()
                    ->entries(),
            );
        }
    }

    private function assertRendererResolvesResource(
        string $architecture,
        string $resourcePackage,
        string $filename,
        string $source,
    ): void {
        $resourceRoot = $this->isAbsolutePath($resourcePackage)
            ? $resourcePackage
            : $this->packagePath . DIRECTORY_SEPARATOR . $resourcePackage;

        $directory = $resourceRoot
            . DIRECTORY_SEPARATOR . 'functions'
            . DIRECTORY_SEPARATOR . 'helpers';

        mkdir($directory, 0777, true);
        file_put_contents($directory . DIRECTORY_SEPARATOR . $filename, $source);

        $builder = new ApplicationContextBuilder();
        $builder->register(
            ApplicationContextKeys::CONFIGURATION,
            new Configuration(['theme' => ['resource_package' => $resourcePackage]]),
        );
        $builder->register(
            ApplicationContextKeys::DIAGNOSTICS,
            new DiagnosticsService(new DiagnosticCollector(), new DiagnosticReportBuilder()),
        );

        $app = new Application();
        $app->setContext($builder->build());

        $renderer = $architecture === 'classic'
            ? new ClassicFunctionsContentRenderer($app, $this->packagePath)
            : new BlockFunctionsContentRenderer($app, $this->packagePath);

        $functions = new Functions(
            new IrId('functions'),
            new FunctionDeclarationCollection([
                new FunctionDeclaration(
                    'helpers',
                    new FunctionType('helper'),
                    new Resource('helpers'),
                    'Helpers',
                    null,
                    ['order' => 1],
                ),
            ]),
            new FunctionRequirementCollection(),
        );

        $rendered = $renderer->render($functions);

        self::assertStringContainsString('function lusoria_helpers()', $rendered);
        self::assertSame(
            [],
            $app->getContext()
                ->get(ApplicationContextKeys::DIAGNOSTICS)
                ->report()
                ->entries(),
        );
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:[\/\\\\]/', $path) === 1
            || str_starts_with($path, '\\\\');
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (new \FilesystemIterator($directory) as $item) {
            if ($item->isDir() && !$item->isLink()) {
                $this->removeDirectory($item->getPathname());
                continue;
            }

            unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
