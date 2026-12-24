<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Composition\Assembler;

use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Configuration\ConfigurationPackageSources;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\Composition\Contracts\RuntimeAssemblerInterface;
use Rombt\ThemeCore\Composition\Definitions\ServiceDefinition;
use Rombt\ThemeCore\Composition\Factory\ServiceFactory;
use Rombt\ThemeCore\Composition\Graph\DependencyGraphBuilder;
use Rombt\ThemeCore\Composition\Lifecycle\LifecycleManager;
use Rombt\ThemeCore\Composition\Registry\ServiceRegistry;
use Rombt\ThemeCore\Composition\Resolution\DependencyResolver;
use Rombt\ThemeCore\Composition\Resolution\ResolutionContext;
use Rombt\ThemeCore\Composition\Resolution\ServiceComposer;
use Rombt\ThemeCore\Composition\Runtime\CompositionRuntime;
use Rombt\ThemeCore\Composition\Startup\BootstrapPipeline;
use Rombt\ThemeCore\Composition\Startup\EagerBootstrapStep;
use Rombt\ThemeCore\Composition\Startup\StartupPhase;
use Rombt\ThemeCore\ThemeConfiguration\ThemePackageRegistryProvider;

final class RuntimeAssembler implements RuntimeAssemblerInterface
{
    public function __construct(private Application $app)
    {
    }

    /**
     * @param ServiceDefinition[] $definitions
     */
    public function assemble(array $definitions): CompositionRuntimeInterface
    {
        $registry = new ServiceRegistry();
        $configuration = $this->app->getContext()->get(ApplicationContextKeys::CONFIGURATION);

        foreach ($definitions as $definition) {
            $registry->register($definition);
        }

        $graph = (new DependencyGraphBuilder())->build($registry);

        $composer = new ServiceComposer(
            $registry,
            new DependencyResolver($graph),
            new ServiceFactory(),
            new LifecycleManager(),
            new ResolutionContext(),
        );

        $startup = new StartupPhase(
            new BootstrapPipeline(),
            [
                new EagerBootstrapStep($registry, $composer),
            ]
        );

        $startup->execute();

        $provider = $composer->get(ThemePackageRegistryProvider::class);
        $sources = $configuration instanceof ConfigurationInterface
            ? ConfigurationPackageSources::from($configuration)
            : null;
        $packagesPath = $sources?->themePackagesPath() ?? (string) $configuration->get('theme.packages_path');

        if ($sources !== null && $sources->isTesting()) {
            $diagnostics = $this->app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
            if ($diagnostics instanceof DiagnosticsService) {
                $diagnostics->create(
                    DiagnosticLevel::INFO,
                    'Theme configuration package source selected.',
                    new DiagnosticContext(['stage' => 'theme_package_loading']),
                    ['packages_path' => $packagesPath, 'package_id' => $sources->themePackageId()],
                );
            }
        }

        return new CompositionRuntime(
            services: $composer,
            packageRegistry: $provider->provide($packagesPath),
        );
    }
}
