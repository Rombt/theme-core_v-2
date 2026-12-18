<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Stages;

use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPagesThemeConcept;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPlatformMappingsThemeConcept;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeIR\Contracts\ThemeIrBuilderInterface;
use Throwable;

final readonly class BuildThemeIrStage implements StageInterface
{
    public function __construct(private ThemeIrBuilderInterface $builder)
    {
    }

    public function execute(ExecutionContext $context, Application $app): StageResult
    {
        try {
            $themePackage = $context->session()->package();
            $hasAssignments = $themePackage->domains()->has(
                new DomainId('page-composition-assignments'),
            );
            $contentPages = $context->session()->getResource(
                SessionKeys::CONTENT_PAGES_THEME_CONCEPT,
            );

            if ($hasAssignments && !$contentPages instanceof ContentPagesThemeConcept) {
                throw new \RuntimeException(
                    'Page Composition Assignments are configured, but resolved Content Pages are unavailable.',
                );
            }

            $platformMappings = $context->session()->getResource(SessionKeys::CONTENT_PLATFORM_MAPPINGS_THEME_CONCEPT);
            if ($hasAssignments && !$platformMappings instanceof ContentPlatformMappingsThemeConcept) {
                throw new \RuntimeException('Page Composition Assignments are configured, but resolved Content Platform Mappings are unavailable.');
            }
            if (!$hasAssignments && $platformMappings instanceof ContentPlatformMappingsThemeConcept) {
                throw new \RuntimeException('Resolved Content Platform Mappings exist, but the Theme Package has no Page Composition Assignments domain.');
            }

            if (!$hasAssignments && $contentPages instanceof ContentPagesThemeConcept) {
                throw new \RuntimeException(
                    'Resolved Content Pages exist, but the Theme Package has no Page Composition Assignments domain.',
                );
            }

            $components = $context->session()->getResource(SessionKeys::THEME_COMPONENTS);
            $themeIr = $this->builder->build($components);

            if ($contentPages instanceof ContentPagesThemeConcept) {
                $themeIr->add($contentPages);
            }

            if ($platformMappings instanceof ContentPlatformMappingsThemeConcept) {
                $themeIr->add($platformMappings);
            }

            $context->session()->setResource(SessionKeys::THEME_IR, $themeIr);

            return new StageResult(success: true);
        } catch (Throwable $exception) {
            return new StageResult(success: false, error: $exception);
        }
    }
}
