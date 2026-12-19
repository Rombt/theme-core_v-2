<?php

declare(strict_types=1);

namespace Tests\Integration\ContentData;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Pipeline\Pipeline;
use Rombt\ThemeCore\Runtime\Pipeline\PipelineExecutor;
use Rombt\ThemeCore\Runtime\Stages\LoadContentConfigurationPackageStage;
use Rombt\ThemeCore\Runtime\Stages\ResolveContentPagesStage;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\ThemeComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\Artifacts\ArtifactCollection;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationIntegrityValidator;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageDiscovery;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageLoader;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageFormatVersion;
use Rombt\ThemeCore\ContentData\Mapping\ContentCompositionMappingResolver;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPagesThemeConcept;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPlatformMappingsThemeConcept;
use Rombt\ThemeCore\Platform\WordPress\WordPressPlatformProvider;
use Rombt\ThemeCore\Runtime\Stages\ValidateContentPlatformMappingsStage;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Session\BuildResources;
use Rombt\ThemeCore\Runtime\Session\BuildSession;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\Runtime\Stages\BuildThemeIrStage;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNode;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionType;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\Node;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeType;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DiscoveredPackage;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionMappingsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodeInputCollection;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodeInputDefinition;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeIR\Contracts\ThemeIrBuilderInterface;
use Rombt\ThemeCore\ThemeIR\ThemeIR;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\NodeFunctionDefinitionCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTreeBuilder;

final class ContentPackageMappingIntegrationTest extends TestCase
{
    public function testSampleThemeAndContentPackagesResolveBothPagesIntoSharedCompositionAndThemeIr(): void
    {
        $projectRoot = dirname(__DIR__, 3);
        $contentRoot = $projectRoot . '/config/content';
        $themeRoot = $projectRoot . '/config/themes/tc2-test';

        $discoveredPackages = iterator_to_array(
            (new ContentConfigurationPackageDiscovery())->discover($contentRoot),
        );
        $discovered = null;
        foreach ($discoveredPackages as $candidate) {
            if ($candidate->id()->value() === 'tc2-demo-content') {
                $discovered = $candidate;
                break;
            }
        }

        self::assertNotNull($discovered, 'The tc2-demo-content fixture package must be discoverable.');
        ContentPackageFormatVersion::assertSupported($discovered->configuration());

        $contentPackage = (new ContentConfigurationPackageLoader(
            (new ContentConfigurationDomainRegistryFactory())->create(),
            new ContentConfigurationIntegrityValidator(),
        ))->load($discovered, true);

        $assignments = new PageCompositionAssignmentsConfiguration(
            require $themeRoot . '/page-composition-assignments.php',
        );
        $mappings = new ContentCompositionMappingsConfiguration(
            require $themeRoot . '/content-composition-mappings.php',
        );

        $node = new Node(
            id: 'page-content',
            type: new NodeType('content'),
            resource: null,
            name: 'Page Content',
            rendering: Rendering::Inline,
            inputs: new NodeInputCollection([
                new NodeInputDefinition('title', 'string', true),
                new NodeInputDefinition('content', 'formatted_content', false),
            ]),
        );
        $composition = new Composition(
            'page-index',
            new CompositionType('template'),
            null,
            Rendering::Template,
            'Demo Page',
            'page-templates/demo-page.php',
        );
        $composition->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode('page-content', 'page-content', null, null, new CompositionNodeCollection()),
        ]));
        $aboutComposition = new Composition(
            'page-about',
            new CompositionType('template'),
            null,
            Rendering::Template,
            'About',
            'page-templates/about.php',
        );
        $aboutComposition->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode('page-content', 'page-content', null, null, new CompositionNodeCollection()),
        ]));

        $nodes = new NodeCollection([$node]);
        $compositions = new CompositionCollection([$composition, $aboutComposition]);
        $resolver = new ContentCompositionMappingResolver(
            new TemplateTreeBuilder($nodes, $compositions, new NodeFunctionDefinitionCollection()),
            $nodes,
            $compositions,
        );

        $resolved = [];
        foreach (['home', 'about'] as $objectId) {
            $result = $resolver->resolve($objectId, $contentPackage, $assignments, $mappings);
            self::assertTrue($result->isValid(), sprintf('Mapping for "%s" must be valid.', $objectId));
            $resolved[$objectId] = $result;
        }

        self::assertCount(2, $resolved);
        self::assertSame('page-index', $resolved['home']->compositionId());
        self::assertSame('page-about', $resolved['about']->compositionId());

        $homeInputs = [];
        foreach ($resolved['home']->inputs() as $input) {
            $homeInputs[$input->inputId()] = $input->value();
        }
        $aboutInputs = [];
        foreach ($resolved['about']->inputs() as $input) {
            $aboutInputs[$input->inputId()] = $input->value();
        }

        self::assertSame('Home', $homeInputs['title']);
        self::assertSame('About', $aboutInputs['title']);
        self::assertSame('resources/content/home.html', $homeInputs['content']);
        self::assertSame('resources/content/about.html', $aboutInputs['content']);

        $themePackage = new ThemeConfigurationPackage(
            new DiscoveredPackage(new PackageId('tc2-test'), [], $themeRoot),
            new DomainCollection([
                new ConfigurationDomain(new DomainId('page-composition-assignments'), $assignments),
                new ConfigurationDomain(new DomainId('content-composition-mappings'), $mappings),
            ]),
        );
        $session = new BuildSession(
            'content-data-integration',
            $themePackage,
            new BuildResources(),
            new ArtifactCollection(),
        );
        $session->setResource(
            SessionKeys::THEME_COMPONENTS,
            new ThemeComponentCollection([
                new ThemeComponent(new ComponentId('nodes'), new NodesComponent($nodes)),
                new ThemeComponent(new ComponentId('compositions'), new CompositionsComponent($compositions)),
            ]),
        );
        $session->setResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE, $contentPackage);
        $session->setResource(
            SessionKeys::CONTENT_PAGES_THEME_CONCEPT,
            new ContentPagesThemeConcept(array_values($resolved)),
        );
        $context = new ExecutionContext(
            $session,
            $this->createStub(CompositionRuntimeInterface::class),
        );
        $builder = new class implements ThemeIrBuilderInterface {
            public function build(ThemeComponentCollection $components): ThemeIR
            {
                return new ThemeIR();
            }
        };

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::DIAGNOSTICS => new DiagnosticsService(
                new DiagnosticCollector(),
                new DiagnosticReportBuilder(),
            ),
        ]));

        $mappingStageResult = (new ValidateContentPlatformMappingsStage(
            new WordPressPlatformProvider(),
        ))->execute($context, $application);
        self::assertTrue(
            $mappingStageResult->isSuccess(),
            $mappingStageResult->getError()?->getMessage() ?? 'Platform mapping stage failed.',
        );

        $stageResult = (new BuildThemeIrStage($builder))->execute($context, $application);

        self::assertTrue($stageResult->isSuccess(), $stageResult->getError()?->getMessage() ?? 'Stage execution failed.');
        $themeIr = $session->getResource(SessionKeys::THEME_IR);
        self::assertInstanceOf(ThemeIR::class, $themeIr);
        self::assertTrue($themeIr->has('content.pages'));
        self::assertTrue($themeIr->has('content.platform_mappings'));
        $platformMappings = $themeIr->get('content.platform_mappings');
        self::assertInstanceOf(ContentPlatformMappingsThemeConcept::class, $platformMappings);
        $templateIdentifiers = $platformMappings->templateIdentifiers();
        ksort($templateIdentifiers, SORT_STRING);
        self::assertSame(
            [
                'about' => 'page-templates/about.php',
                'home' => 'page-templates/demo-page.php',
            ],
            $templateIdentifiers,
        );

        $themePages = $themeIr->get('content.pages');
        self::assertInstanceOf(ContentPagesThemeConcept::class, $themePages);
        self::assertCount(2, $themePages->pages());
        self::assertSame(['home', 'about'], array_map(
            static fn ($page): string => $page->objectId(),
            $themePages->pages(),
        ));
    }

    public function testContentDataStagesExecuteInOrderAndPopulateThemeIr(): void
    {
        $projectRoot = dirname(__DIR__, 3);
        $contentRoot = $projectRoot . '/config/content';
        $themeRoot = $projectRoot . '/config/themes/tc2-test';

        $assignments = new PageCompositionAssignmentsConfiguration(
            require $themeRoot . '/page-composition-assignments.php',
        );
        $mappings = new ContentCompositionMappingsConfiguration(
            require $themeRoot . '/content-composition-mappings.php',
        );
        $themePackage = new ThemeConfigurationPackage(
            new DiscoveredPackage(new PackageId('tc2-test'), [], $themeRoot),
            new DomainCollection([
                new ConfigurationDomain(new DomainId('page-composition-assignments'), $assignments),
                new ConfigurationDomain(new DomainId('content-composition-mappings'), $mappings),
            ]),
        );

        $configuration = new class($contentRoot) implements ConfigurationInterface {
            public function __construct(private readonly string $contentRoot)
            {
            }

            public function get(string $key): mixed
            {
                return $key === 'content.packages_path' ? $this->contentRoot : null;
            }

            public function all(): array
            {
                return ['content' => ['packages_path' => $this->contentRoot]];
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

        $node = new Node(
            id: 'page-content',
            type: new NodeType('content'),
            resource: null,
            name: 'Page Content',
            rendering: Rendering::Inline,
            inputs: new NodeInputCollection([
                new NodeInputDefinition('title', 'string', true),
                new NodeInputDefinition('content', 'formatted_content', false),
            ]),
        );
        $composition = new Composition(
            'page-index',
            new CompositionType('template'),
            null,
            Rendering::Template,
            'Demo Page',
            'page-templates/demo-page.php',
        );
        $composition->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode('page-content', 'page-content', null, null, new CompositionNodeCollection()),
        ]));
        $aboutComposition = new Composition(
            'page-about',
            new CompositionType('template'),
            null,
            Rendering::Template,
            'About',
            'page-templates/about.php',
        );
        $aboutComposition->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode('page-content', 'page-content', null, null, new CompositionNodeCollection()),
        ]));
        $components = new ThemeComponentCollection([
            new ThemeComponent(new ComponentId('nodes'), new NodesComponent(new NodeCollection([$node]))),
            new ThemeComponent(new ComponentId('compositions'), new CompositionsComponent(new CompositionCollection([$composition, $aboutComposition]))),
        ]);

        $buildComponentsStage = new class($components) implements StageInterface {
            public function __construct(private readonly ThemeComponentCollection $components)
            {
            }

            public function execute(ExecutionContext $context, Application $app): StageResult
            {
                $context->session()->setResource(SessionKeys::THEME_COMPONENTS, $this->components);

                return new StageResult(success: true);
            }
        };
        $themeIrBuilder = new class implements ThemeIrBuilderInterface {
            public function build(ThemeComponentCollection $components): ThemeIR
            {
                return new ThemeIR();
            }
        };

        $session = new BuildSession(
            'tc2-content-data-pipeline',
            $themePackage,
            new BuildResources(),
            new ArtifactCollection(),
        );
        $context = new ExecutionContext(
            $session,
            $this->createStub(CompositionRuntimeInterface::class),
        );

        (new PipelineExecutor())->execute(
            new Pipeline([
                new LoadContentConfigurationPackageStage(),
                $buildComponentsStage,
                new ValidateContentPlatformMappingsStage(new WordPressPlatformProvider()),
                new ResolveContentPagesStage(),
                new BuildThemeIrStage($themeIrBuilder),
            ]),
            $context,
            $application,
        );

        self::assertSame('tc2-demo-content', $session->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE)->id()->value());
        $themeIr = $session->getResource(SessionKeys::THEME_IR);
        self::assertInstanceOf(ThemeIR::class, $themeIr);
        self::assertTrue($themeIr->has('content.pages'));
        self::assertTrue($themeIr->has('content.platform_mappings'));
        $platformMappings = $themeIr->get('content.platform_mappings');
        self::assertInstanceOf(ContentPlatformMappingsThemeConcept::class, $platformMappings);
        $templateIdentifiers = $platformMappings->templateIdentifiers();
        ksort($templateIdentifiers, SORT_STRING);
        self::assertSame(
            [
                'about' => 'page-templates/about.php',
                'home' => 'page-templates/demo-page.php',
            ],
            $templateIdentifiers,
        );

        $pages = $themeIr->get('content.pages');
        self::assertInstanceOf(ContentPagesThemeConcept::class, $pages);
        self::assertCount(2, $pages->pages());

        $objectIds = array_map(
            static fn ($page): string => $page->objectId(),
            $pages->pages(),
        );
        sort($objectIds, SORT_STRING);
        self::assertSame(['about', 'home'], $objectIds);

        $titles = [];
        foreach ($pages->pages() as $page) {
            foreach ($page->inputs() as $input) {
                if ($input->inputId() === 'title') {
                    $titles[$page->objectId()] = $input->value();
                }
            }
        }
        self::assertSame(['about' => 'About', 'home' => 'Home'], $titles);
    }

}
