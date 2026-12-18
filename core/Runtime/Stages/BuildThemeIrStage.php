<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Stages;

use Throwable;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPagesThemeConcept;
use Rombt\ThemeCore\ThemeIR\Contracts\ThemeIrBuilderInterface;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;

final readonly class BuildThemeIrStage implements StageInterface
{
    public function __construct(private ThemeIrBuilderInterface $builder)
    {
    }

    public function execute(ExecutionContext $context, Application $app): StageResult
    {
        try {
            $components = $context->session()->getResource(SessionKeys::THEME_COMPONENTS);
            $themeIr = $this->builder->build($components);

            $resources = $context->session()->getResources()->all();
            $themePackage = $context->session()->package();
            $themeDomainIds = [];
            foreach ($themePackage->domains()->all() as $domain) {
                $themeDomainIds[] = $domain->id()->value();
            }
            sort($themeDomainIds, SORT_STRING);
            $resourceKey = SessionKeys::CONTENT_PAGES_THEME_CONCEPT;
            $resourceExists = array_key_exists($resourceKey, $resources);
            $contentPages = $resourceExists ? $resources[$resourceKey] : null;

            if (getenv('THEME_CORE_DUMP_CONTENT_PAGES') === '1') {
                $this->dumpContentPagesResource(
                    $resourceExists,
                    $contentPages,
                    array_keys($resources),
                    $themePackage->id()->value(),
                    $themeDomainIds,
                );
            }

            if ($contentPages instanceof ContentPagesThemeConcept) {
                $themeIr->add($contentPages);
            }

            $context->session()->setResource(SessionKeys::THEME_IR, $themeIr);

            return new StageResult(
                success: true,
            );
        } catch (Throwable $e) {
            return new StageResult(
                success: false,
                error: $e,
            );
        }
    }

    /**
     * @param list<string> $resourceKeys
     */
    private function dumpContentPagesResource(
        bool $resourceExists,
        mixed $resource,
        array $resourceKeys,
        string $themePackageId,
        array $themeDomainIds,
    ): void {
        $data = [
            'theme_package_id' => $themePackageId,
            'theme_domain_ids' => $themeDomainIds,
            'has_page_composition_assignments' => in_array('page-composition-assignments', $themeDomainIds, true),
            'resource_key' => SessionKeys::CONTENT_PAGES_THEME_CONCEPT,
            'resource_exists' => $resourceExists,
            'resource_type' => $resourceExists ? get_debug_type($resource) : null,
            'session_resource_keys' => $resourceKeys,
        ];

        if ($resource instanceof ContentPagesThemeConcept) {
            $pages = [];

            foreach ($resource->pages() as $page) {
                $inputs = [];

                foreach ($page->inputs() as $input) {
                    $inputs[] = [
                        'path' => $input->path(),
                        'node_id' => $input->nodeId(),
                        'input_id' => $input->inputId(),
                        'value' => $input->value(),
                        'source_field' => $input->sourceField(),
                    ];
                }

                $pages[] = [
                    'object_id' => $page->objectId(),
                    'content_type' => $page->contentType(),
                    'composition_id' => $page->compositionId(),
                    'inputs' => $inputs,
                ];
            }

            $data['concept_id'] = $resource->id();
            $data['page_count'] = count($pages);
            $data['pages'] = $pages;
        }

        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_PARTIAL_OUTPUT_ON_ERROR,
        );

        fwrite(
            STDERR,
            PHP_EOL . "=== CONTENT PAGES SESSION RESOURCE ===" . PHP_EOL
                . ($json === false ? 'Unable to encode Content Pages session resource.' : $json)
                . PHP_EOL,
        );
    }
}
