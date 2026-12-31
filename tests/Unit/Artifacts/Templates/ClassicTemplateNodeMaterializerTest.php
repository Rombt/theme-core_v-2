<?php

declare(strict_types=1);

namespace Tests\Unit\Artifacts\Templates;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplateNodeMaterializer;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplatePathResolver;
use Rombt\ThemeCore\Configuration\Configuration;
use Rombt\ThemeCore\Contracts\Logging\LoggerInterface;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\Resource;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateIdentity;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateNodeType;

final class ClassicTemplateNodeMaterializerTest extends TestCase
{
    private string $packagePath;

    protected function setUp(): void
    {
        $this->packagePath = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'theme-core-template-materializer-'
            . bin2hex(random_bytes(5));

        $resourceDirectory = $this->packagePath
            . DIRECTORY_SEPARATOR . 'resources'
            . DIRECTORY_SEPARATOR . 'components'
            . DIRECTORY_SEPARATOR . 'test';

        mkdir($resourceDirectory, 0777, true);
        file_put_contents(
            $this->packagePath . DIRECTORY_SEPARATOR . 'package.php',
            "<?php return ['build' => ['strict' => false]];",
        );
        file_put_contents(
            $resourceDirectory . DIRECTORY_SEPARATOR . 'classic.php',
            '<main>@slot_1</main>',
        );
    }

    protected function tearDown(): void
    {
        $resourceFile = $this->packagePath
            . DIRECTORY_SEPARATOR . 'resources'
            . DIRECTORY_SEPARATOR . 'components'
            . DIRECTORY_SEPARATOR . 'test'
            . DIRECTORY_SEPARATOR . 'classic.php';

        if (is_file($resourceFile)) {
            unlink($resourceFile);
        }

        $directories = [
            $this->packagePath . DIRECTORY_SEPARATOR . 'resources'
                . DIRECTORY_SEPARATOR . 'components'
                . DIRECTORY_SEPARATOR . 'test',
            $this->packagePath . DIRECTORY_SEPARATOR . 'resources'
                . DIRECTORY_SEPARATOR . 'components',
            $this->packagePath . DIRECTORY_SEPARATOR . 'resources',
        ];

        foreach ($directories as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }

        $packageFile = $this->packagePath . DIRECTORY_SEPARATOR . 'package.php';
        if (is_file($packageFile)) {
            unlink($packageFile);
        }

        if (is_dir($this->packagePath)) {
            rmdir($this->packagePath);
        }
    }

    public function testSoftBuildModeDoesNotReportUnusedSlotsForResourceNodes(): void
    {
        $diagnostics = new DiagnosticsService(
            new DiagnosticCollector(),
            new DiagnosticReportBuilder(),
        );

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::CONFIGURATION => new Configuration([
                'theme' => ['resource_package' => 'resources'],
            ]),
            ApplicationContextKeys::DIAGNOSTICS => $diagnostics,
            ApplicationContextKeys::LOGGER => $this->createStub(LoggerInterface::class),
        ]));

        $materializer = new ClassicTemplateNodeMaterializer(
            new ClassicTemplatePathResolver(),
            $application,
            $this->packagePath,
        );

        $node = new TemplateNode(
            id: 'resource-node',
            nodeId: 'resource-node',
            compositionId: null,
            type: new TemplateNodeType('test'),
            resource: new Resource('test'),
            function: null,
            rendering: Rendering::Inline,
            slot: null,
        );

        $result = $materializer->materialize(
            $node,
            new TemplateIdentity('unit-template'),
        );

        self::assertSame('<main></main>', $result->content());
        self::assertSame([], $diagnostics->collector()->entries());
    }

    public function testStructuralRootMaterializesChildrenInDeclarationOrder(): void
    {
        $diagnostics = new DiagnosticsService(
            new DiagnosticCollector(),
            new DiagnosticReportBuilder(),
        );

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::CONFIGURATION => new Configuration([
                'theme' => ['resource_package' => 'resources'],
            ]),
            ApplicationContextKeys::DIAGNOSTICS => $diagnostics,
            ApplicationContextKeys::LOGGER => $this->createStub(LoggerInterface::class),
        ]));

        $materializer = new ClassicTemplateNodeMaterializer(
            new ClassicTemplatePathResolver(),
            $application,
            $this->packagePath,
        );

        $result = $materializer->materializeTemplateRoot(
            $this->templateRoot([
                $this->child('header', Rendering::Header),
                $this->child('footer', Rendering::Footer),
            ]),
            new TemplateIdentity('unit-template'),
        );

        self::assertSame(
            "<?php get_header(); ?>\n\n<?php get_footer(); ?>\n",
            $result->content(),
        );
        self::assertSame([], $diagnostics->collector()->entries());
    }

    public function testStructuralRootWithoutChildrenProducesEmptyContent(): void
    {
        $diagnostics = new DiagnosticsService(
            new DiagnosticCollector(),
            new DiagnosticReportBuilder(),
        );

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::CONFIGURATION => new Configuration([
                'theme' => ['resource_package' => 'resources'],
            ]),
            ApplicationContextKeys::DIAGNOSTICS => $diagnostics,
            ApplicationContextKeys::LOGGER => $this->createStub(LoggerInterface::class),
        ]));

        $materializer = new ClassicTemplateNodeMaterializer(
            new ClassicTemplatePathResolver(),
            $application,
            $this->packagePath,
        );

        $result = $materializer->materializeTemplateRoot(
            $this->templateRoot([]),
            new TemplateIdentity('unit-template'),
        );

        self::assertSame('', $result->content());
        self::assertSame([], $diagnostics->collector()->entries());
    }

    public function testStructuralRootRejectsChildSlotsAndContinuesWithOtherChildren(): void
    {
        $diagnostics = new DiagnosticsService(
            new DiagnosticCollector(),
            new DiagnosticReportBuilder(),
        );

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::CONFIGURATION => new Configuration([
                'theme' => ['resource_package' => 'resources'],
            ]),
            ApplicationContextKeys::DIAGNOSTICS => $diagnostics,
            ApplicationContextKeys::LOGGER => $this->createStub(LoggerInterface::class),
        ]));

        $materializer = new ClassicTemplateNodeMaterializer(
            new ClassicTemplatePathResolver(),
            $application,
            $this->packagePath,
        );

        $result = $materializer->materializeTemplateRoot(
            $this->templateRoot([
                $this->child('slotted-header', Rendering::Header, 1),
                $this->child('footer', Rendering::Footer),
            ]),
            new TemplateIdentity('unit-template'),
        );

        self::assertSame("<?php get_footer(); ?>\n", $result->content());
        self::assertCount(1, $diagnostics->collector()->entries());
    }

    public function testResourceBasedRootStillMaterializesChildrenThroughSlots(): void
    {
        $diagnostics = new DiagnosticsService(
            new DiagnosticCollector(),
            new DiagnosticReportBuilder(),
        );

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::CONFIGURATION => new Configuration([
                'theme' => ['resource_package' => 'resources'],
            ]),
            ApplicationContextKeys::DIAGNOSTICS => $diagnostics,
            ApplicationContextKeys::LOGGER => $this->createStub(LoggerInterface::class),
        ]));

        $materializer = new ClassicTemplateNodeMaterializer(
            new ClassicTemplatePathResolver(),
            $application,
            $this->packagePath,
        );

        $result = $materializer->materializeTemplateRoot(
            $this->templateRoot([
                $this->child('header', Rendering::Header, 1),
            ], new Resource('test')),
            new TemplateIdentity('unit-template'),
        );

        self::assertSame('<main><?php get_header(); ?></main>', $result->content());
        self::assertSame([], $diagnostics->collector()->entries());
    }

    /**
     * @param list<TemplateNode> $children
     */
    private function templateRoot(array $children, ?Resource $resource = null): TemplateNode
    {
        return new TemplateNode(
            id: 'template-root',
            nodeId: null,
            compositionId: 'template-root',
            type: new TemplateNodeType('template'),
            resource: $resource,
            function: null,
            rendering: Rendering::Template,
            slot: null,
            children: $children,
        );
    }

    private function child(string $id, Rendering $rendering, ?int $slot = null): TemplateNode
    {
        return new TemplateNode(
            id: $id,
            nodeId: $id,
            compositionId: null,
            type: new TemplateNodeType('test'),
            resource: null,
            function: null,
            rendering: $rendering,
            slot: $slot,
        );
    }

}
