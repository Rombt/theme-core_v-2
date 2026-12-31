<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration;

use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionDomainRegistryFactory;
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
use Rombt\ThemeCore\ThemeConfiguration\Domains\Functions\FunctionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Functions\FunctionsValidator;

final readonly class ThemeConfigurationPackageLoaderFactory
{
    public function create(): PackageLoader
    {
        $base = new DomainRegistry([
            'templates' => new DomainRegistration(new DomainId('templates'), TemplatesConfiguration::class, new TemplatesValidator()),
            'entities' => new DomainRegistration(new DomainId('entities'), EntitiesConfiguration::class, new EntitiesValidator()),
            'compositions' => new DomainRegistration(new DomainId('compositions'), CompositionsConfiguration::class, new CompositionsValidator()),
            'queries' => new DomainRegistration(new DomainId('queries'), QueriesConfiguration::class, new QueriesValidator()),
            'workflows' => new DomainRegistration(new DomainId('workflows'), WorkflowsConfiguration::class, new WorkflowsValidator()),
            'design-systems' => new DomainRegistration(new DomainId('design-systems'), DesignSystemsConfiguration::class, new DesignSystemsValidator()),
            'assets' => new DomainRegistration(new DomainId('assets'), AssetsConfiguration::class, new AssetsValidator()),
            'static_resources' => new DomainRegistration(new DomainId('static_resources'), StaticResourcesConfiguration::class, new StaticResourcesValidator()),
            'integrations' => new DomainRegistration(new DomainId('integrations'), IntegrationsConfiguration::class, new IntegrationsValidator()),
            'nodes' => new DomainRegistration(new DomainId('nodes'), NodesConfiguration::class, new NodesValidator()),
            'functions' => new DomainRegistration(new DomainId('functions'), FunctionsConfiguration::class, new FunctionsValidator()),
        ]);

        return new PackageLoader(
            (new ContentCompositionDomainRegistryFactory())->extend($base),
        );
    }
}
