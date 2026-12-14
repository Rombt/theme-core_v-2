<?php

declare(strict_types=1);

namespace Tests\Unit\Artifacts\Templates;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\ArtifactCollection;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplateArtifactGenerator;
use Rombt\ThemeCore\Artifacts\Templates\Contracts\TemplateNodeMaterializerInterface;
use Rombt\ThemeCore\Artifacts\Templates\Contracts\TemplateTreeRendererInterface;
use Rombt\ThemeCore\Artifacts\Templates\TemplateMaterializationResult;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplatePathResolver;
use Rombt\ThemeCore\Contracts\Logging\LoggerInterface;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\Resource;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\Template;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTree;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\Templates;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateIdentity;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateNodeType;
use Rombt\ThemeCore\ThemeIR\IrId;
use Rombt\ThemeCore\ThemeIR\ThemeIR;

final class ClassicTemplateArtifactGeneratorTest extends TestCase
{
    public function testGeneratesOneTemplatePartArtifactForAReusableDefinition(): void
    {
        $renderer = $this->createStub(TemplateTreeRendererInterface::class);
        $renderer->method('render')->willReturn('<?php // rendered template');

        $nodeMaterializer = $this->createStub(TemplateNodeMaterializerInterface::class);
        $nodeMaterializer
            ->method('materializeTemplatePart')
            ->willReturn(new TemplateMaterializationResult('<?php // shared part'));

        $diagnostics = new DiagnosticsService(
            new DiagnosticCollector(),
            new DiagnosticReportBuilder(),
        );
        $logger = $this->createStub(LoggerInterface::class);

        $app = new Application();
        $app->setContext(new ApplicationContext([
            ApplicationContextKeys::DIAGNOSTICS => $diagnostics,
            ApplicationContextKeys::LOGGER => $logger,
        ]));

        $generator = new ClassicTemplateArtifactGenerator(
            $renderer,
            $nodeMaterializer,
            new ClassicTemplatePathResolver(),
            $app,
        );

        $templatePartReference = static fn (string $id): TemplateNode => new TemplateNode(
            id: $id,
            nodeId: null,
            compositionId: 'shared-part',
            type: new TemplateNodeType('layout'),
            resource: new Resource('sections/shared-part'),
            function: null,
            rendering: Rendering::TemplatePart,
            slot: 1,
            destination: 'template-parts/layout/shared-part.php',
        );

        $templateRoot = static fn (string $id): TemplateNode => new TemplateNode(
            id: $id,
            nodeId: null,
            compositionId: $id,
            type: new TemplateNodeType('template'),
            resource: null,
            function: null,
            rendering: Rendering::Template,
            slot: null,
            children: [
                $templatePartReference($id . '-part-a'),
                $templatePartReference($id . '-part-b'),
            ],
        );

        $templates = new Templates(
            id: new IrId('templates'),
            templates: new TemplateCollection([
                new Template(
                    new TemplateIdentity('front-page'),
                    new TemplateTree([$templateRoot('front-page')]),
                ),
                new Template(
                    new TemplateIdentity('page'),
                    new TemplateTree([$templateRoot('page')]),
                ),
            ]),
            templatePartDefinitions: [
                new TemplateNode(
                    id: 'shared-part',
                    nodeId: null,
                    compositionId: 'shared-part',
                    type: new TemplateNodeType('layout'),
                    resource: new Resource('sections/shared-part'),
                    function: null,
                    rendering: Rendering::TemplatePart,
                    slot: null,
                    destination: 'template-parts/layout/shared-part.php',
                ),
            ],
        );

        $ir = new ThemeIR();
        $ir->add($templates);

        $artifacts = new ArtifactCollection();
        $generator->generate($ir, $artifacts);

        self::assertCount(3, $artifacts);

        $templatePartArtifacts = array_values(array_filter(
            $artifacts->all(),
            static fn ($artifact): bool => $artifact->metadata()['role'] === 'template-part',
        ));

        self::assertCount(1, $templatePartArtifacts);
        self::assertSame(
            'template-parts/layout/shared-part.php',
            $templatePartArtifacts[0]->destination(),
        );
        self::assertSame(
            'shared-part',
            $templatePartArtifacts[0]->metadata()['definition_id'],
        );
    }
}
