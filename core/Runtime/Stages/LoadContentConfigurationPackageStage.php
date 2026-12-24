<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Stages;

use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Configuration\ConfigurationPackageSources;
use Rombt\ThemeCore\Configuration\Exception\PackageSourceException;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationIntegrityValidator;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageDiscovery;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageLoader;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageFormatVersion;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Throwable;

final readonly class LoadContentConfigurationPackageStage implements StageInterface
{
    public function execute(ExecutionContext $context, Application $app): StageResult
    {
        $failureCategory = 'core';
        $packagesPath = null;
        $packageId = null;

        try {
            $themePackage = $context->session()->package();
            $failureCategory = 'package';
            $assignmentId = new DomainId('page-composition-assignments');
            if (!$themePackage->domains()->has($assignmentId)) {
                return new StageResult(success: true);
            }

            $assignments = $themePackage->domains()->get($assignmentId)->configuration();
            if (!$assignments instanceof PageCompositionAssignmentsConfiguration) {
                throw new \RuntimeException('Page Composition Assignments domain has an invalid configuration type.');
            }

            $failureCategory = 'core';
            $configuration = $app->getContext()->get(ApplicationContextKeys::CONFIGURATION);
            $diagnostics = $app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
            if (!$configuration instanceof ConfigurationInterface || !$diagnostics instanceof DiagnosticsService) {
                throw new \RuntimeException('Application configuration or diagnostics service is unavailable.');
            }

            $sources = ConfigurationPackageSources::from($configuration);
            $failureCategory = $sources->isTesting() ? 'test_environment' : 'core';
            $sourceDetails = $sources->sourceDetails('content');
            $packagesPath = $sourceDetails['path'];

            if (defined('THEME_CORE_TESTING') && THEME_CORE_TESTING === true) {
                $diagnostics->create(
                    DiagnosticLevel::INFO,
                    'Content configuration package source selected.',
                    new DiagnosticContext(['stage' => 'content_package_loading']),
                    [
                        'packages_path' => $packagesPath,
                        'source_kind' => $sourceDetails['kind'],
                        'test_mode' => $sourceDetails['mode'],
                    ],
                );
            }
            if (!is_string($packagesPath) || trim($packagesPath) === '') {
                throw new \RuntimeException('Configuration field [content.packages_path] is required when page assignments are configured.');
            }

            $packageId = $assignments->contentPackage();
            $failureCategory = 'package';
            $matches = [];
            foreach ((new ContentConfigurationPackageDiscovery())->discover($packagesPath) as $candidate) {
                if ($candidate->id()->value() === $packageId) {
                    $matches[] = $candidate;
                }
            }
            if (count($matches) !== 1) {
                throw new \RuntimeException(sprintf(
                    'Expected exactly one Content Configuration Package "%s"; found %d.',
                    $assignments->contentPackage(),
                    count($matches),
                ));
            }

            $discovered = $matches[0];
            $failureCategory = 'compatibility';
            ContentPackageFormatVersion::assertSupported($discovered->configuration());
            $failureCategory = 'package';

            $build = $themePackage->configuration()['build'] ?? [];
            $strict = is_array($build) ? ($build['strict'] ?? true) : true;
            if (!is_bool($strict)) {
                throw new \RuntimeException('Theme package field [build.strict] must be bool.');
            }

            $loader = new ContentConfigurationPackageLoader(
                (new ContentConfigurationDomainRegistryFactory())->create(),
                new ContentConfigurationIntegrityValidator(),
            );
            $contentPackage = $loader->load($discovered, $strict);
            foreach ($contentPackage->contentObjectDiagnostics() as $entry) {
                $diagnostics->collector()->record($entry);
            }

            $context->session()->setResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE, $contentPackage);
            return new StageResult(success: true);
        } catch (Throwable $exception) {
            if ($exception instanceof PackageSourceException) {
                $failureCategory = 'test_environment';
            }

            if ($app->hasContext()) {
                $diagnostics = $app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
                if ($diagnostics instanceof DiagnosticsService) {
                    $diagnostics->create(
                        DiagnosticLevel::ERROR,
                        $exception->getMessage(),
                        new DiagnosticContext(['stage' => 'content_package_loading']),
                        [
                            'category' => $failureCategory,
                            'package_type' => 'content',
                            'package_id' => $packageId,
                            'source_path' => $packagesPath,
                            'exception' => $exception::class,
                            'previous_exception' => $exception->getPrevious()?->getMessage(),
                        ],
                    );
                }
            }

            return new StageResult(success: false, error: $exception);
        }
    }
}
