<?php

declare(strict_types=1);

use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalogFactory;
use Rombt\ThemeCore\Artifacts\ArtifactCollectionFactory;
use Rombt\ThemeCore\Bootstrap\BootstrapperFactory;
use Rombt\ThemeCore\Bootstrap\BootstrapRegistry;
use Rombt\ThemeCore\Bootstrap\Bootstrappers\CompositionBootstrapper;
use Rombt\ThemeCore\Bootstrap\Bootstrappers\CreateApplicationContextBuilderBootstrapper;
use Rombt\ThemeCore\Bootstrap\Bootstrappers\CreateDiagnosticsBootstrapper;
use Rombt\ThemeCore\Bootstrap\Bootstrappers\CreateLoggerBootstrapper;
use Rombt\ThemeCore\Bootstrap\Bootstrappers\FinalizeApplicationContextBootstrapper;
use Rombt\ThemeCore\Bootstrap\Bootstrappers\LoadConfigurationBootstrapper;
use Rombt\ThemeCore\Bootstrap\Bootstrappers\SetInternalEncodingBootstrapper;
use Rombt\ThemeCore\Bootstrap\Bootstrappers\SetProjectRootBootstrapper;
use Rombt\ThemeCore\Bootstrap\Kernel;
use Rombt\ThemeCore\Bootstrap\KernelContext;
use Rombt\ThemeCore\Composition\Assembler\RuntimeAssembler;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportRenderer;
use Rombt\ThemeCore\Infrastructure\Logging\Writers\CompositeWriter;
use Rombt\ThemeCore\Infrastructure\Logging\Writers\ConsoleWriter;
use Rombt\ThemeCore\Infrastructure\Logging\Writers\FilesystemWriter;
use Rombt\ThemeCore\Runtime\BuildRunner;
use Rombt\ThemeCore\Runtime\Context\ExecutionContextFactory;
use Rombt\ThemeCore\Runtime\ExecutionRuntime;
use Rombt\ThemeCore\Runtime\Pipeline\Pipeline;
use Rombt\ThemeCore\Runtime\Pipeline\PipelineExecutor;
use Rombt\ThemeCore\Runtime\Result\BuildResultFactory;
use Rombt\ThemeCore\Runtime\RuntimeKernel;
use Rombt\ThemeCore\Runtime\Session\BuildSessionFactory;
use Rombt\ThemeCore\Runtime\Stages\WriteThemeArtifactsStage;
use Rombt\ThemeCore\Runtime\Stages\FinalizeBuildStage;
use Rombt\ThemeCore\ThemeConfiguration\RegistryPackageSelector;
use Rombt\ThemeCore\ThemeConfiguration\PackageLoader;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\BuildFormatThemeResolver;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistration;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistry;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Templates\TemplatesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Templates\TemplatesValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Entities\EntitiesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Entities\EntitiesValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Queries\QueriesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Queries\QueriesValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Workflows\WorkflowsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Workflows\WorkflowsValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\DesignSystems\DesignSystemsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\DesignSystems\DesignSystemsValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Assets\AssetsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Assets\AssetsValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources\StaticResourcesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources\StaticResourcesValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations\IntegrationsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations\IntegrationsValidator;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesValidator;
use Rombt\ThemeCore\Artifacts\ArtifactGeneratorRegistryFactory;
use Rombt\ThemeCore\Artifacts\ThemeArtifactGenerator;
use Rombt\ThemeCore\Runtime\Stages\GenerateIrArtifactsStage;
use Rombt\ThemeCore\Artifacts\Generators\CompositionArtifactGenerator;
use Rombt\ThemeCore\Artifacts\Generators\FunctionsPhpArtifactGenerator;
// use Rombt\ThemeCore\Artifacts\Renderers\WordPressFunctionsRenderer;
// use Rombt\ThemeCore\WordPress\Assets\AssetRegistrationBuilder;
use Rombt\ThemeCore\Runtime\Stages\BuildThemeIRStage;
use Rombt\ThemeCore\Runtime\Stages\BuildThemeComponentsStage;
use Rombt\ThemeCore\Runtime\Stages\LoadContentConfigurationPackageStage;
use Rombt\ThemeCore\Runtime\Stages\LoadProvisioningConfigurationPackageStage;
use Rombt\ThemeCore\Runtime\Stages\ResolveContentPagesStage;
use Rombt\ThemeCore\Runtime\Stages\ValidateContentPlatformMappingsStage;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionDomainRegistryFactory;
use Rombt\ThemeCore\ThemeConfiguration\SelectedPackageProvider;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentBuilderRegistry;
use Rombt\ThemeCore\ThemeComponents\Preparation\ThemeComponentResourcePreparer;
use Rombt\ThemeCore\ThemeComponents\Domains\Assets\AssetsComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\Domains\StaticResources\StaticResourcesComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\Domains\Templates\TemplatesComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\Domains\DesignSystems\DesignSystemsComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\Domains\Integrations\IntegrationsComponentBuilder;
use Rombt\ThemeCore\ThemeIR\ThemeIRBuilder;
use Rombt\ThemeCore\ThemeIR\ThemeIRResolverRegistry;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplatesThemeIRResolver;
use Rombt\ThemeCore\ThemeIR\Domains\DesignSystems\DesignSystemsThemeIRResolver;
use Rombt\ThemeCore\ThemeIR\Domains\Assets\AssetsThemeIRResolver;
use Rombt\ThemeCore\ThemeIR\Domains\StaticResources\StaticResourcesThemeIrResolver;
use Rombt\ThemeCore\ThemeIR\Domains\Integrations\IntegrationsThemeIRResolver;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponentBuilder;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\ConventionResourceResolver;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollectionBuilder;
use Rombt\ThemeCore\Artifacts\Styles\StyleCssArtifactGenerator;
use Rombt\ThemeCore\Artifacts\Styles\StyleCssContentRenderer;
use Rombt\ThemeCore\Artifacts\Styles\StyleCssPathResolver;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Functions\FunctionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Functions\FunctionsValidator;
use Rombt\ThemeCore\ThemeComponents\Domains\Functions\FunctionsComponentBuilder;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionsThemeIrResolver;
use Rombt\ThemeCore\ThemeIR\Domains\Functions\FunctionRequirementCollector;
use Rombt\ThemeCore\Artifacts\StaticResources\StaticResourceReader;
use Rombt\ThemeCore\Artifacts\StaticResources\StaticResourceArtifactGenerator;
use Rombt\ThemeCore\Runtime\Stages\FormatThemeStage;
use Rombt\ThemeCore\Runtime\Process\ExternalProcessRunner;
use Rombt\ThemeCore\Runtime\Formatters\HtmlBeautifyThemeFormatter;
use Rombt\ThemeCore\Runtime\Formatters\PhpcbfThemeFormatter;

require_once dirname(__DIR__) . '/../vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| Application Bootstrap
|--------------------------------------------------------------------------
*/

$app = new Application();

$bootstrapRegistry = new BootstrapRegistry();

$bootstrapRegistry->register(CreateApplicationContextBuilderBootstrapper::class);
$bootstrapRegistry->register(SetInternalEncodingBootstrapper::class);
$bootstrapRegistry->register(LoadConfigurationBootstrapper::class);
$bootstrapRegistry->register(CreateDiagnosticsBootstrapper::class);
$bootstrapRegistry->register(CreateLoggerBootstrapper::class);
$bootstrapRegistry->register(CompositionBootstrapper::class);
$bootstrapRegistry->register(FinalizeApplicationContextBootstrapper::class);
$bootstrapRegistry->register(SetProjectRootBootstrapper::class);

$kernel = new Kernel(
    $app,
    $bootstrapRegistry,
    new BootstrapperFactory(),
    new KernelContext(),
    dirname(__DIR__, 2),
);

$kernel->bootstrap();
$definitions        = $kernel->context()->getServiceDefinitions();
$compositionRuntime = ( new RuntimeAssembler($app) )->assemble($definitions);

/*
|--------------------------------------------------------------------------
| Runtime
|--------------------------------------------------------------------------
*/
/** @var \Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface $configuration */
$configuration = $app->getContext()->get(ApplicationContextKeys::CONFIGURATION);

/** @var \Rombt\ThemeCore\Contracts\Logging\LoggerInterface $logger */
$logger = $app->getContext()->get(ApplicationContextKeys::LOGGER);

/** @var \Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService $diagnostics */
$diagnostics = $app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);


$packageLoader = new PackageLoader(
        (new ContentCompositionDomainRegistryFactory())->extend(new DomainRegistry(
            array(
                'templates' => new DomainRegistration(
                    id: new DomainId('templates'),
                    domainClass: TemplatesConfiguration::class,
                    validator: new TemplatesValidator(),
                ),
                'entities' => new DomainRegistration(
                    id: new DomainId('entities'),
                    domainClass: EntitiesConfiguration::class,
                    validator: new EntitiesValidator(),
                ),
                'compositions' => new DomainRegistration(
                    id: new DomainId('compositions'),
                    domainClass: CompositionsConfiguration::class,
                    validator: new CompositionsValidator(),
                ),
                'queries' => new DomainRegistration(
                    id: new DomainId('queries'),
                    domainClass: QueriesConfiguration::class,
                    validator: new QueriesValidator(),
                ),
                'workflows' => new DomainRegistration(
                    id: new DomainId('workflows'),
                    domainClass: WorkflowsConfiguration::class,
                    validator: new WorkflowsValidator(),
                ),
                'design-systems' => new DomainRegistration(
                    id: new DomainId('design-systems'),
                    domainClass: DesignSystemsConfiguration::class,
                    validator: new DesignSystemsValidator(),
                ),
                'assets' => new DomainRegistration(
                    id: new DomainId('assets'),
                    domainClass: AssetsConfiguration::class,
                    validator: new AssetsValidator(),
                ),
                'static_resources' => new DomainRegistration(
                    id: new DomainId('static_resources'),
                    domainClass: StaticResourcesConfiguration::class,
                    validator: new StaticResourcesValidator(),
                ),
                'integrations' => new DomainRegistration(
                    id: new DomainId('integrations'),
                    domainClass: IntegrationsConfiguration::class,
                    validator: new IntegrationsValidator(),
                ),
                'nodes' => new DomainRegistration(
                    id: new DomainId('nodes'),
                    domainClass: NodesConfiguration::class,
                    validator: new NodesValidator(),
                ),
                'functions' => new DomainRegistration(
                    id: new DomainId('functions'),
                    domainClass: FunctionsConfiguration::class,
                    validator: new FunctionsValidator(),
                ),
            ),
        )),
    );

$packageProvider = new SelectedPackageProvider(
    $configuration,
    new RegistryPackageSelector($compositionRuntime->packageRegistry()),
    $packageLoader,
);

$packageId = new PackageId(
    \Rombt\ThemeCore\Configuration\ConfigurationPackageSources::from($configuration)->themePackageId()
);
$packageRegistration = $compositionRuntime->packageRegistry()->get($packageId);
$targetPlatform = \Rombt\ThemeCore\Platform\TargetPlatform::fromPackage($packageRegistration);
$platformProvider = (new \Rombt\ThemeCore\Platform\PlatformRegistry([
    new \Rombt\ThemeCore\Platform\WordPress\WordPressPlatformProvider(),
]))->resolve($targetPlatform);

$loadedPackage = $packageProvider->provide();

$loadedPackages = [$loadedPackage];
foreach ($compositionRuntime->packageRegistry()->all() as $registration) {
    if ($registration->id()->value() === $loadedPackage->id()->value()) {
        continue;
    }

    try {
        $loadedPackages[] = $packageProvider->loadPackage($registration);
    } catch (\Throwable $exception) {
        $diagnostics->create(
            DiagnosticLevel::WARNING,
            'Theme configuration package was skipped while building the Component Library Catalog.',
            new DiagnosticContext(['stage' => 'component_library_catalog']),
            [
                'package_id' => $registration->id()->value(),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ],
        );
    }
}

$componentLibraryCatalog = (new ComponentLibraryCatalogFactory())->create($loadedPackages);
foreach ($componentLibraryCatalog->diagnostics() as $libraryDiagnostic) {
    $diagnostics->create(
        DiagnosticLevel::WARNING,
        $libraryDiagnostic->message,
        new DiagnosticContext(['stage' => 'component_library_catalog']),
        [
            'code' => $libraryDiagnostic->code,
            'package_id' => $libraryDiagnostic->packageId,
            'library_id' => $libraryDiagnostic->libraryId,
        ],
    );
}
$compositionRuntime->services()->registerInstance(ComponentLibraryCatalog::class, $componentLibraryCatalog);


if (getenv('THEME_CORE_OPERATION') === 'development-sync-export') {
    $projectId = getenv('THEME_CORE_SYNC_PROJECT_ID');
    $blogId = filter_var(getenv('THEME_CORE_SYNC_BLOG_ID'), FILTER_VALIDATE_INT);

    if (!is_string($projectId) || trim($projectId) === '' || !is_int($blogId) || $blogId < 1) {
        throw new RuntimeException('Development Sync export requires valid project_id and positive blog_id.');
    }

    $declaration = (new \Rombt\ThemeCore\Provisioning\DevelopmentSync\DevelopmentSyncDeclarationProvider(
        $configuration,
    ))->provide($loadedPackage, $projectId, $blogId);

    fwrite(STDOUT, $declaration->toJson() . PHP_EOL);
    exit(0);
}
$integrationsDomainId = new DomainId('integrations');
$integrationConfiguration = new \Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations\IntegrationsConfiguration([]);
if ($loadedPackage->domains()->has($integrationsDomainId)) {
    $domainConfiguration = $loadedPackage->domains()->get($integrationsDomainId)->configuration();
    if (!$domainConfiguration instanceof \Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations\IntegrationsConfiguration) {
        throw new RuntimeException('Integrations domain has an invalid configuration type.');
    }
    $integrationConfiguration = $domainConfiguration;
}

// Concrete integrations are registered here by the application composition root.
$registeredIntegrations = [];
$integrationRegistry = new \Rombt\ThemeCore\Integration\IntegrationRegistry($registeredIntegrations);
$resolvedIntegrations = $integrationRegistry->resolveConfigured($targetPlatform, $integrationConfiguration);
$initializableIntegrations = [];
foreach ($resolvedIntegrations as $integration) {
    if ($integration instanceof \Rombt\ThemeCore\Integration\Contracts\InitializableIntegrationInterface) {
        $initializableIntegrations[] = $integration;
    }
}
(new \Rombt\ThemeCore\Integration\IntegrationInitializer())->initialize(
    $initializableIntegrations,
    new \Rombt\ThemeCore\Integration\IntegrationContext($targetPlatform, $platformProvider->descriptor()),
);


$renderingArchitecture = $packageProvider->architecture();
if (!$platformProvider->descriptor()->supports('rendering.' . $renderingArchitecture->value)) {
    throw new RuntimeException(sprintf(
        'Target platform "%s" does not support rendering architecture "%s".',
        $targetPlatform->id()->value(),
        $renderingArchitecture->value,
    ));
}

$packagePath = $packageRegistration->path();
$formatThemeEnabled = (new BuildFormatThemeResolver())->resolve($loadedPackage->configuration());

$htmlBeautifyConfiguration = null;
$phpcbfConfiguration = null;
if ($formatThemeEnabled) {
    $themeFormatterConfiguration = $configuration->get('formatters.theme');
    if (!is_array($themeFormatterConfiguration)) {
        throw new RuntimeException('Configuration key [formatters.theme] must be an array.');
    }

    $htmlBeautifyConfiguration = $themeFormatterConfiguration['html_beautify'] ?? null;
    $phpcbfConfiguration = $themeFormatterConfiguration['phpcbf'] ?? null;
    if (!is_array($htmlBeautifyConfiguration) || !is_string($htmlBeautifyConfiguration['executable'] ?? null)) {
        throw new RuntimeException('Configuration key [formatters.theme.html_beautify.executable] must be string.');
    }
    if (!is_array($phpcbfConfiguration) || !is_string($phpcbfConfiguration['executable'] ?? null) || !is_string($phpcbfConfiguration['standard'] ?? null)) {
        throw new RuntimeException('Configuration keys [formatters.theme.phpcbf.executable] and [formatters.theme.phpcbf.standard] must be strings.');
    }
}

/*
|--------------------------------------------------------------------------
| Execution Runtime
|--------------------------------------------------------------------------
|
| Platform resolution selects platform-specific artifact generators.
| RuntimeKernel remains responsible for executing the build pipeline.
*/

$runtimeKernel = new RuntimeKernel(
    new BuildRunner(
        new BuildSessionFactory(
            new ArtifactCollectionFactory(),
        ),
        new ExecutionContextFactory(),
        new ExecutionRuntime(
            new BuildResultFactory(),
            new PipelineExecutor(),
        ),
        $compositionRuntime,
        $packageProvider,
        $app,
    ),
);


$architectureGenerators = $platformProvider->artifactGeneratorFactory()->create(
    $renderingArchitecture,
    new \Rombt\ThemeCore\Platform\PlatformBuildContext($app, $packagePath, $configuration),
);

$pipeline = new Pipeline(
    array(

        new LoadContentConfigurationPackageStage(),
        new LoadProvisioningConfigurationPackageStage(),

        new BuildThemeComponentsStage(
            new ThemeComponentBuilder(
                new ThemeComponentBuilderRegistry(
                    array(
                        new NodesComponentBuilder(),
                        new TemplatesComponentBuilder(),
                        new CompositionsComponentBuilder(
                            new CompositionCollectionBuilder(),
                        ),
                        new AssetsComponentBuilder(),
                        new StaticResourcesComponentBuilder(),
                        new DesignSystemsComponentBuilder(),
                        new IntegrationsComponentBuilder(),
                        new FunctionsComponentBuilder(),
                    )
                ),
            ),
            new ThemeComponentResourcePreparer(),
        ),

        new ValidateContentPlatformMappingsStage($platformProvider),

        new ResolveContentPagesStage(),

        new BuildThemeIRStage(
            new ThemeIRBuilder(
                new ThemeIRResolverRegistry(
                    resolvers: array(
                        // Compositions используются TemplatesThemeIRResolver
                        // для построения Templates IR concept.
                        new TemplatesThemeIRResolver(),

                        new DesignSystemsThemeIRResolver(),
                        new AssetsThemeIRResolver($diagnostics),
                        new StaticResourcesThemeIrResolver(),
                        new IntegrationsThemeIRResolver(),
                    ),
                    finalResolvers: array(
                        new FunctionsThemeIrResolver(
                            new FunctionRequirementCollector(),
                        ),
                    ),
                ),
            ),
        ),

        new GenerateIrArtifactsStage(
            new ThemeArtifactGenerator(
                ( new ArtifactGeneratorRegistryFactory() )->create(
                    array_merge(
                        [
                            new StyleCssArtifactGenerator(
                                new StyleCssContentRenderer(),
                                new StyleCssPathResolver(),
                                $app,
                            ),
                        ],
                        [
                            new StaticResourceArtifactGenerator(
                                new StaticResourceReader($app, $packagePath),
                            ),
                        ],
                        $architectureGenerators,
                    ),
                ),
                $app
            ),
        ),

        new WriteThemeArtifactsStage(
            $configuration
        ),

        ...($formatThemeEnabled ? [
            new FormatThemeStage(
                array(
                    new HtmlBeautifyThemeFormatter(new ExternalProcessRunner(), $app, $htmlBeautifyConfiguration['executable']),
                    new PhpcbfThemeFormatter(new ExternalProcessRunner(), $app, $phpcbfConfiguration['executable'], $phpcbfConfiguration['standard']),
                ),
            ),
        ] : []),

        new FinalizeBuildStage(),
    )
);


$result = $runtimeKernel->execute($pipeline);


    echo PHP_EOL;
    echo 'Build Status: ';
    echo $result->getStatus();
    echo PHP_EOL;

if ($result->getError() !== null) {
    $error = $result->getError();
    $errorOutput = getenv('TEMPLIX_BUILD_PROTOCOL') === '1'
        ? STDERR
        : STDOUT;

    fwrite($errorOutput, 'Build Error: ' . $error->getMessage() . PHP_EOL);
    fwrite($errorOutput, 'File: ' . $error->getFile() . PHP_EOL);
    fwrite($errorOutput, 'Line: ' . $error->getLine() . PHP_EOL);
}

/*
|--------------------------------------------------------------------------
| Runtime Shutdown
|--------------------------------------------------------------------------
*/


    $logger->write(
        new DiagnosticEntry(
            level: DiagnosticLevel::INFO,
            message: 'Project execution completed successfully',
            context: new DiagnosticContext(
                array(
                    'stage' => 'runtime_finish',
                )
            ),
            metadata: array(
                'build_status' => $result->getStatus(),
            ),
            timestamp: new DateTimeImmutable(),
        )
    );

    $diagnosticsFilePath = $configuration->get(
        'diagnostic.path'
    );

    if (! is_string($diagnosticsFilePath)) {
        throw new RuntimeException(
            'Configuration key "diagnostic.path" must be string.'
        );
    }

    $writer = new CompositeWriter(
        array(
            new ConsoleWriter(
                toStderr: getenv('TEMPLIX_BUILD_PROTOCOL') === '1',
            ),
            new FilesystemWriter($diagnosticsFilePath),
        )
    );

    $reportRenderer = new DiagnosticReportRenderer();

    $writer->write(
        $reportRenderer->render(
            $diagnostics->report()
        )
    );

    return $app;
