<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Stages;

use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Mapping\ContentCompositionMappingResolver;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPagesThemeConcept;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodesComponent;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionMappingsConfiguration;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\NodeFunctionDefinitionCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTreeBuilder;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Throwable;

final readonly class ResolveContentPagesStage implements StageInterface
{
    public function execute(ExecutionContext $context, Application $app): StageResult
    {
        try {
            $contentPackage = $context->session()->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE);
            if (!$contentPackage instanceof ContentConfigurationPackage) {
                return new StageResult(success: true);
            }

            $themePackage = $context->session()->package();
            $assignments = $themePackage->domains()->get(new DomainId('page-composition-assignments'))->configuration();
            $mappings = $themePackage->domains()->get(new DomainId('content-composition-mappings'))->configuration();
            if (
                !$assignments instanceof PageCompositionAssignmentsConfiguration
                || !$mappings instanceof ContentCompositionMappingsConfiguration
            ) {
                throw new \RuntimeException('Content assignment or mapping domain has an invalid configuration type.');
            }

            $components = $context->session()->getResource(SessionKeys::THEME_COMPONENTS);
            if (!$components instanceof ThemeComponentCollection) {
                throw new \RuntimeException('Theme Components are unavailable for Content Mapping resolution.');
            }
            $nodesComponent = $this->component($components, 'nodes');
            $compositionsComponent = $this->component($components, 'compositions');
            if (!$nodesComponent instanceof NodesComponent || !$compositionsComponent instanceof CompositionsComponent) {
                throw new \RuntimeException('Nodes or Compositions component is unavailable.');
            }

            $nodes = $nodesComponent->nodes();
            $compositions = $compositionsComponent->compositions();
            $resolver = new ContentCompositionMappingResolver(
                new TemplateTreeBuilder($nodes, $compositions, new NodeFunctionDefinitionCollection()),
                $nodes,
                $compositions,
            );

            $diagnostics = $app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
            if (!$diagnostics instanceof DiagnosticsService) {
                throw new \RuntimeException('Diagnostics service is unavailable.');
            }

            $objectIds = array_keys($assignments->assignments());
            sort($objectIds, SORT_STRING);
            $results = [];
            foreach ($objectIds as $objectId) {
                $result = $resolver->resolve($objectId, $contentPackage, $assignments, $mappings);
                foreach ($result->errors() as $entry) {
                    $diagnostics->collector()->record($entry);
                }
                if (!$result->isValid()) {
                    throw new \RuntimeException(sprintf(
                        'Content-to-Composition Mapping failed for Content Object "%s" (%d diagnostic error(s)).',
                        $objectId,
                        count($result->errors()),
                    ));
                }
                $results[] = $result;
            }

            $context->session()->setResource(
                SessionKeys::CONTENT_PAGES_THEME_CONCEPT,
                new ContentPagesThemeConcept($results),
            );
            return new StageResult(success: true);
        } catch (Throwable $exception) {
            $diagnostics = $app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
            if ($diagnostics instanceof DiagnosticsService) {
                $diagnostics->create(
                    DiagnosticLevel::ERROR,
                    $exception->getMessage(),
                    new DiagnosticContext(['stage' => 'content_page_mapping']),
                    ['exception' => $exception::class],
                );
            }
            return new StageResult(success: false, error: $exception);
        }
    }

    private function component(ThemeComponentCollection $components, string $id): ?object
    {
        return $components->find(new ComponentId($id))?->component();
    }
}
