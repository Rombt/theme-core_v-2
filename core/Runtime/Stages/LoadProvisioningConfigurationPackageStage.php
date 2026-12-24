<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Stages;

use RuntimeException;
use Throwable;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Configuration\ConfigurationPackageSources;
use Rombt\ThemeCore\Configuration\Exception\PackageSourceException;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\Platform\RenderingArchitecture;
use Rombt\ThemeCore\Platform\TargetPlatform;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackageDiscovery;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackageLoader;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;

final readonly class LoadProvisioningConfigurationPackageStage implements StageInterface
{
    public function execute(ExecutionContext $context, Application $app): StageResult
    {
        $failureCategory = 'core';
        $packagesPath = null;
        $provisioningPackageId = null;

        try {
            $themePackage = $context->session()->package();
            $failureCategory = 'package';
            $demoConfiguration = $themePackage->configuration()['demo_import'] ?? null;

            if ($demoConfiguration === null) {
                return new StageResult(success: true);
            }
            if (!is_array($demoConfiguration)) {
                throw new RuntimeException('Theme package field [demo_import] must be an array.');
            }
            if (array_diff(array_keys($demoConfiguration), ['provisioning_package', 'name', 'menu']) !== []) {
                throw new RuntimeException('Theme package field [demo_import] contains unsupported configuration keys.');
            }
            if (array_key_exists('name', $demoConfiguration) && (!is_string($demoConfiguration['name']) || trim($demoConfiguration['name']) === '')) {
                throw new RuntimeException('Theme package field [demo_import.name] must be a non-empty string.');
            }

            $targetPlatform = TargetPlatform::fromPackage($themePackage);
            if ($targetPlatform->id()->value() !== 'wordpress') {
                throw new RuntimeException('Theme package demo_import configuration is currently supported for WordPress only.');
            }
            $architecture = RenderingArchitecture::fromPackage($themePackage);
            if ($architecture !== RenderingArchitecture::Classic) {
                throw new RuntimeException('WordPress demo_import is currently supported for the Classic architecture only.');
            }

            $provisioningPackageId = $demoConfiguration['provisioning_package'] ?? null;
            if (!is_string($provisioningPackageId) || trim($provisioningPackageId) === '') {
                throw new RuntimeException('Theme package field [demo_import.provisioning_package] is required.');
            }

            $contentPackage = $context->session()->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE);
            if (!$contentPackage instanceof ContentConfigurationPackage) {
                throw new RuntimeException('Content Configuration Package must be loaded before the Provisioning Configuration Package.');
            }

            $failureCategory = 'core';
            $configuration = $app->getContext()->get(\Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys::CONFIGURATION);
            if (!$configuration instanceof ConfigurationInterface) {
                throw new RuntimeException('Application configuration is unavailable.');
            }

            $sources = ConfigurationPackageSources::from($configuration);
            $failureCategory = $sources->isTesting() ? 'test_environment' : 'core';
            $sourceDetails = $sources->sourceDetails('provisioning');
            $packagesPath = $sourceDetails['path'];

            if (defined('THEME_CORE_TESTING') && THEME_CORE_TESTING === true) {
                $diagnostics = $app->getContext()->get(ApplicationContextKeys::DIAGNOSTICS);
                if ($diagnostics instanceof DiagnosticsService) {
                    $diagnostics->create(
                        DiagnosticLevel::INFO,
                        'Provisioning configuration package source selected.',
                        new DiagnosticContext(['stage' => 'provisioning_package_loading']),
                        [
                            'packages_path' => $packagesPath,
                            'source_kind' => $sourceDetails['kind'],
                            'test_mode' => $sourceDetails['mode'],
                        ],
                    );
                }
            }
            if (!is_string($packagesPath) || trim($packagesPath) === '') {
                throw new RuntimeException('Configuration field [provisioning.packages_path] is required when demo_import is configured.');
            }

            $failureCategory = 'package';
            $matches = [];
            foreach ((new ProvisioningConfigurationPackageDiscovery())->discover($packagesPath) as $candidate) {
                if ($candidate->id()->value() === $provisioningPackageId) {
                    $matches[] = $candidate;
                }
            }
            if (count($matches) !== 1) {
                throw new RuntimeException(sprintf(
                    'Expected exactly one Provisioning Configuration Package "%s"; found %d.',
                    $provisioningPackageId,
                    count($matches),
                ));
            }

            $provisioningConfiguration = $matches[0]->configuration();
            $failureCategory = 'compatibility';
            if (($provisioningConfiguration['format_version'] ?? null) !== 1) {
                throw new RuntimeException('Provisioning Configuration Package requires format_version = 1.');
            }
            if (($provisioningConfiguration['content_package'] ?? null) !== $contentPackage->id()->value()) {
                throw new RuntimeException(sprintf(
                    'Provisioning package references Content Configuration Package "%s"; "%s" was supplied.',
                    (string) ($provisioningConfiguration['content_package'] ?? ''),
                    $contentPackage->id()->value(),
                ));
            }

            $failureCategory = 'package';
            $loader = new ProvisioningConfigurationPackageLoader(
                (new ProvisioningConfigurationDomainRegistryFactory())->create(),
            );
            $provisioningPackage = $loader->load($matches[0], $contentPackage);
            $context->session()->setResource(SessionKeys::PROVISIONING_CONFIGURATION_PACKAGE, $provisioningPackage);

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
                        new DiagnosticContext(['stage' => 'provisioning_package_loading']),
                        [
                            'category' => $failureCategory,
                            'package_type' => 'provisioning',
                            'package_id' => $provisioningPackageId,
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
