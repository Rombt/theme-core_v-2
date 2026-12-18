<?php

declare(strict_types=1);

namespace Tests\Unit\Runtime\Stages;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\ArtifactCollection;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageId;
use Rombt\ThemeCore\ContentData\Mapping\ContentCompositionMappingResolver;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPagesThemeConcept;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPlatformMappingsThemeConcept;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Session\BuildResources;
use Rombt\ThemeCore\Runtime\Session\BuildSession;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\Runtime\Stages\BuildThemeIrStage;
use Rombt\ThemeCore\Runtime\Stages\LoadContentConfigurationPackageStage;
use Rombt\ThemeCore\Runtime\Stages\ResolveContentPagesStage;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\ThemeComponent;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNode;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionType;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\Node;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeType;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DiscoveredPackage;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionMappingsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodeInputCollection;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodeInputDefinition;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeIR\Contracts\ThemeIrBuilderInterface;
use Rombt\ThemeCore\ThemeIR\ThemeIR;

final class ContentDataPipelineStagesTest extends TestCase
{
    public function testLoadStageLoadsConfiguredContentPackageIntoBuildSession(): void
    {
        $projectRoot = dirname(__DIR__, 4);
        $session = $this->session($this->themePackage(true, true, 'tc2-demo-content'));
        $application = $this->applicationWithConfiguration(
            $projectRoot . '/config/content',
        );

        $result = (new LoadContentConfigurationPackageStage())->execute(
            $this->context($session),
            $application,
        );

        self::assertTrue($result->isSuccess(), $result->getError()?->getMessage() ?? 'Stage execution failed.');
        $contentPackage = $session->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE);
        self::assertInstanceOf(ContentConfigurationPackage::class, $contentPackage);
        self::assertSame('tc2-demo-content', $contentPackage->id()->value());
        self::assertCount(2, $contentPackage->contentObjects());
        self::assertSame('Home', $contentPackage->contentObjects()->get('home')->fields()['title']);
        self::assertSame('About', $contentPackage->contentObjects()->get('about')->fields()['title']);
    }

    public function testLoadStageFailsWhenConfiguredContentPackageCannotBeResolved(): void
    {
        $projectRoot = dirname(__DIR__, 4);
        $session = $this->session($this->themePackage(true, true, 'missing-content'));
        $application = $this->applicationWithConfiguration(
            $projectRoot . '/config/content',
        );

        $result = (new LoadContentConfigurationPackageStage())->execute(
            $this->context($session),
            $application,
        );

        self::assertFalse($result->isSuccess());
        self::assertStringContainsString('found 0', $result->getError()?->getMessage() ?? 'Stage execution failed.');
        self::assertNull($session->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE));
    }

    public function testLoadStageSkipsContentWhenThemeHasNoAssignments(): void
    {
        $session = $this->session($this->themePackage(false, false));
        $result = (new LoadContentConfigurationPackageStage())->execute(
            $this->context($session),
            new Application(),
        );

        self::assertTrue($result->isSuccess());
        self::assertNull($session->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE));
    }

    public function testResolveStageFailsWhenAssignmentsExistButContentPackageIsMissing(): void
    {
        $session = $this->session($this->themePackage(true, true));
        $result = (new ResolveContentPagesStage())->execute($this->context($session), new Application());

        self::assertFalse($result->isSuccess());
        self::assertStringContainsString('Content Configuration Package is unavailable', $result->getError()?->getMessage() ?? 'Stage execution failed.');
    }

    public function testResolveStageFailsWhenMappingsDomainIsMissing(): void
    {
        $session = $this->session($this->themePackage(true, false));
        $session->setResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE, $this->contentPackage());

        $result = (new ResolveContentPagesStage())->execute($this->context($session), $this->applicationWithDiagnostics());

        self::assertFalse($result->isSuccess());
        self::assertStringContainsString('Mappings domain is missing', $result->getError()?->getMessage() ?? 'Stage execution failed.');
    }

    public function testResolveStageIsOptionalWhenThemeHasNoAssignmentsAndNoContentPackage(): void
    {
        $session = $this->session($this->themePackage(false, false));
        $result = (new ResolveContentPagesStage())->execute($this->context($session), new Application());

        self::assertTrue($result->isSuccess());
        self::assertNull($session->getResource(SessionKeys::CONTENT_PAGES_THEME_CONCEPT));
    }

    public function testResolveStageCreatesContentPagesConceptFromPackageAndMappings(): void
    {
        $session = $this->session($this->themePackage(true, true));
        $session->setResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE, $this->contentPackage());

        $node = new Node(
            id: 'hero',
            type: new NodeType('template'),
            resource: null,
            name: 'Hero',
            rendering: Rendering::Inline,
            inputs: new NodeInputCollection([new NodeInputDefinition('title', 'string', true)]),
        );
        $composition = new Composition('homepage', new CompositionType('template'), null, Rendering::Template);
        $composition->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode('hero', 'hero', null, null, new CompositionNodeCollection()),
        ]));
        $session->setResource(SessionKeys::THEME_COMPONENTS, new ThemeComponentCollection([
            new ThemeComponent(new ComponentId('nodes'), new NodesComponent(new NodeCollection([$node]))),
            new ThemeComponent(new ComponentId('compositions'), new CompositionsComponent(new CompositionCollection([$composition]))),
        ]));

        $result = (new ResolveContentPagesStage())->execute($this->context($session), $this->applicationWithDiagnostics());

        self::assertTrue($result->isSuccess(), $result->getError()?->getMessage() ?? 'Stage execution failed.');
        $concept = $session->getResource(SessionKeys::CONTENT_PAGES_THEME_CONCEPT);
        self::assertInstanceOf(ContentPagesThemeConcept::class, $concept);
        self::assertCount(1, $concept->pages());
        self::assertSame('home', $concept->pages()[0]->objectId());
        self::assertSame('Home', $concept->pages()[0]->inputs()[0]->value());
    }

    public function testBuildThemeIrFailsWhenAssignmentsHaveNoResolvedContentPages(): void
    {
        $session = $this->session($this->themePackage(true, true));
        $result = (new BuildThemeIrStage($this->themeIrBuilder()))->execute($this->context($session), new Application());

        self::assertFalse($result->isSuccess());
        self::assertStringContainsString('resolved Content Pages are unavailable', $result->getError()?->getMessage() ?? 'Stage execution failed.');
        self::assertNull($session->getResource(SessionKeys::THEME_IR));
    }

    public function testBuildThemeIrAddsResolvedContentPagesConcept(): void
    {
        $session = $this->session($this->themePackage(true, true));
        $concept = new ContentPagesThemeConcept([]);
        $session->setResource(SessionKeys::CONTENT_PAGES_THEME_CONCEPT, $concept);
        $session->setResource(SessionKeys::CONTENT_PLATFORM_MAPPINGS_THEME_CONCEPT, new ContentPlatformMappingsThemeConcept(['home' => 'page-templates/home.php']));

        $result = (new BuildThemeIrStage($this->themeIrBuilder()))->execute($this->context($session), new Application());

        self::assertTrue($result->isSuccess(), $result->getError()?->getMessage() ?? 'Stage execution failed.');
        $themeIr = $session->getResource(SessionKeys::THEME_IR);
        self::assertInstanceOf(ThemeIR::class, $themeIr);
        self::assertTrue($themeIr->has('content.pages'));
        self::assertSame($concept, $themeIr->get('content.pages'));
        self::assertTrue($themeIr->has('content.platform_mappings'));
        self::assertSame(['home' => 'page-templates/home.php'], $themeIr->get('content.platform_mappings')->templateIdentifiers());
    }

    public function testBuildThemeIrAllowsThemesWithoutContentAssignments(): void
    {
        $session = $this->session($this->themePackage(false, false));
        $result = (new BuildThemeIrStage($this->themeIrBuilder()))->execute($this->context($session), new Application());

        self::assertTrue($result->isSuccess(), $result->getError()?->getMessage() ?? 'Stage execution failed.');
        self::assertInstanceOf(ThemeIR::class, $session->getResource(SessionKeys::THEME_IR));
        self::assertFalse($session->getResource(SessionKeys::THEME_IR)->has('content.pages'));
        self::assertFalse($session->getResource(SessionKeys::THEME_IR)->has('content.platform_mappings'));
    }

    public function testBuildThemeIrRejectsOrphanedContentPagesConcept(): void
    {
        $session = $this->session($this->themePackage(false, false));
        $session->setResource(SessionKeys::CONTENT_PAGES_THEME_CONCEPT, new ContentPagesThemeConcept([]));

        $result = (new BuildThemeIrStage($this->themeIrBuilder()))->execute($this->context($session), new Application());

        self::assertFalse($result->isSuccess());
        self::assertStringContainsString('no Page Composition Assignments domain', $result->getError()?->getMessage() ?? 'Stage execution failed.');
    }

    private function themePackage(bool $withAssignments, bool $withMappings, string $contentPackageId = 'sample-content'): ThemeConfigurationPackage
    {
        $domains = [];
        if ($withAssignments) {
            $domains[] = new ConfigurationDomain(
                new DomainId('page-composition-assignments'),
                new PageCompositionAssignmentsConfiguration([
                    'content_package' => $contentPackageId,
                    'assignments' => ['home' => ['composition' => 'homepage']],
                ]),
            );
        }
        if ($withMappings) {
            $domains[] = new ConfigurationDomain(
                new DomainId('content-composition-mappings'),
                new ContentCompositionMappingsConfiguration([
                    'mappings' => [
                        'sample-content' => [
                            'page' => [
                                'homepage' => [[
                                    'source' => 'title',
                                    'target' => ['path' => ['hero'], 'input' => 'title'],
                                ]],
                            ],
                        ],
                    ],
                ]),
            );
        }

        return new ThemeConfigurationPackage(
            new DiscoveredPackage(new PackageId('test-theme'), [], '/test/theme'),
            new DomainCollection($domains),
        );
    }

    private function contentPackage(): ContentConfigurationPackage
    {
        $model = new ContentModelConfiguration([
            'page' => [
                'fields' => ['title' => ['type' => 'string', 'required' => true]],
            ],
        ]);

        return new ContentConfigurationPackage(
            new ContentPackageId('sample-content'),
            '/test/content',
            [],
            new DomainCollection([new ConfigurationDomain(new DomainId('content-model'), $model)]),
            new ContentObjectCollection([new ContentObject('home', 'page', ['title' => 'Home'], [])]),
        );
    }

    private function themeIrBuilder(): ThemeIrBuilderInterface
    {
        return new class implements ThemeIrBuilderInterface {
            public function build(ThemeComponentCollection $components): ThemeIR
            {
                return new ThemeIR();
            }
        };
    }

    private function applicationWithConfiguration(string $packagesPath): Application
    {
        $configuration = new class($packagesPath) implements ConfigurationInterface {
            public function __construct(private readonly string $packagesPath)
            {
            }

            public function get(string $key): mixed
            {
                return $key === 'content.packages_path' ? $this->packagesPath : null;
            }

            public function all(): array
            {
                return ['content' => ['packages_path' => $this->packagesPath]];
            }
        };

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::CONFIGURATION => $configuration,
            ApplicationContextKeys::DIAGNOSTICS => new DiagnosticsService(
                new DiagnosticCollector(),
                new DiagnosticReportBuilder(),
            ),
        ]));

        return $application;
    }

    private function applicationWithDiagnostics(): Application
    {
        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::DIAGNOSTICS => new DiagnosticsService(
                new DiagnosticCollector(),
                new DiagnosticReportBuilder(),
            ),
        ]));

        return $application;
    }

    private function session(ThemeConfigurationPackage $package): BuildSession
    {
        $session = new BuildSession('test-session', $package, new BuildResources(), new ArtifactCollection());
        $session->setResource(SessionKeys::THEME_COMPONENTS, new ThemeComponentCollection());

        return $session;
    }

    private function context(BuildSession $session): ExecutionContext
    {
        return new ExecutionContext($session, $this->createStub(CompositionRuntimeInterface::class));
    }
}
