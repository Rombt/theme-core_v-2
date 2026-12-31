<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Composition\Assembler;

use InvalidArgumentException;
use Rombt\ThemeCore\Application\Application;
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

final class CompositionRuntimeFactory
{
    public function create(string $projectRoot): CompositionRuntimeContext
    {
        $resolvedProjectRoot = realpath($projectRoot);
        if ($resolvedProjectRoot === false || !is_dir($resolvedProjectRoot)) {
            throw new InvalidArgumentException('Theme Core project root must be an existing directory.');
        }

        $application = new Application();
        $registry = new BootstrapRegistry();

        $registry->register(CreateApplicationContextBuilderBootstrapper::class);
        $registry->register(SetInternalEncodingBootstrapper::class);
        $registry->register(LoadConfigurationBootstrapper::class);
        $registry->register(CreateDiagnosticsBootstrapper::class);
        $registry->register(CreateLoggerBootstrapper::class);
        $registry->register(CompositionBootstrapper::class);
        $registry->register(FinalizeApplicationContextBootstrapper::class);
        $registry->register(SetProjectRootBootstrapper::class);

        $kernel = new Kernel(
            $application,
            $registry,
            new BootstrapperFactory(),
            new KernelContext(),
            $resolvedProjectRoot,
        );
        $kernel->bootstrap();

        $runtime = (new RuntimeAssembler($application))->assemble(
            $kernel->context()->getServiceDefinitions(),
        );

        return new CompositionRuntimeContext($application, $kernel, $runtime);
    }
}
