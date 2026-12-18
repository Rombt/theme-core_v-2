<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Runtime\\Stages;

use Throwable;
use Rombt\\ThemeCore\\Application\\Application;
use Rombt\\ThemeCore\\Application\\Contracts\\ApplicationContextKeys;
use Rombt\\ThemeCore\\ContentData\\ThemeIR\\ContentPagesThemeConcept;
use Rombt\\ThemeCore\\ThemeIR\\Contracts\\ThemeIrBuilderInterface;
use Rombt\\ThemeCore\\Runtime\\Context\\ExecutionContext;
use Rombt\\ThemeCore\\Runtime\\Contracts\\StageInterface;
use Rombt\\ThemeCore\\Runtime\\Result\\StageResult;
use Rombt\\ThemeCore\\Runtime\\Session\\SessionKeys;

final readonly class BuildThemeIrStage implements StageInterface
{
    public function __construct(private ThemeIrBuilderInterface $builder)
    {
    }

    public function execute(ExecutionContext $context, Application $app): StageResult
    {
        try {
            $components = $context->session()->getResource(SessionKeys::THEME_COMPONENTS);

            // !! log !!
            $logger = $app->getContext()->get(ApplicationContextKeys::LOGGER);
            // $logger->dump('BuildThemeIrStage    $components = ');
            // $logger->dump($components);

            $themeIr = $this->builder->build($components);
            $contentPages = $context->session()->getResource(SessionKeys::CONTENT_PAGES_THEME_CONCEPT);
            if ($contentPages instanceof ContentPagesThemeConcept) {
                $themeIr->add($contentPages);

                if (getenv('THEME_CORE_DUMP_CONTENT_PAGES') === '1') {
                    $this->dumpContentPages($contentPages);
                }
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

    private function dumpContentPages(ContentPagesThemeConcept $concept): void
    {
        $pages = [];

        foreach ($concept->pages() as $page) {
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

        $json = json_encode(
            [
                'theme_ir_concept' => $concept->id(),
                'pages' => $pages,
            ],
            JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_PARTIAL_OUTPUT_ON_ERROR,
        );

        fwrite(
            STDERR,
            PHP_EOL . "=== CONTENT PAGES IN THEME IR ===" . PHP_EOL
                . ($json === false ? 'Unable to encode Content Pages Theme IR.' : $json)
                . PHP_EOL,
        );
    }
}
