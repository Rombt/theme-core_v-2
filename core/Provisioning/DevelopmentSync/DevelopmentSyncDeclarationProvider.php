<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\DevelopmentSync;

use InvalidArgumentException;
use Rombt\ThemeCore\Artifacts\ThemeBuildPathResolver;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationIntegrityValidator;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageDiscovery;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackageLoader;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageFormatVersion;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationDomainRegistryFactory;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackageDiscovery;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackageLoader;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;
use RuntimeException;

/**
 * Application service that prepares a Development Sync declaration from the
 * currently selected Theme, Content and Provisioning Configuration Packages.
 *
 * This service is intentionally invoked outside the Compiler Pipeline.
 */
final readonly class DevelopmentSyncDeclarationProvider
{
    public function __construct(
        private ConfigurationInterface $configuration,
        private DevelopmentSyncDeclarationExporter $exporter = new DevelopmentSyncDeclarationExporter(),
        private ThemePageTemplateFileValidator $pageTemplateFileValidator = new ThemePageTemplateFileValidator(),
        private ThemeBuildPathResolver $themeBuildPathResolver = new ThemeBuildPathResolver(),
    ) {
    }

    public function provide(
        ThemeConfigurationPackage $themePackage,
        string $projectId,
        int $blogId,
    ): DevelopmentSyncDeclaration {
        $themeConfiguration = $themePackage->configuration();

        $assignmentsDomainId = new DomainId('page-composition-assignments');
        if (!$themePackage->domains()->has($assignmentsDomainId)) {
            throw new RuntimeException(
                'Development Sync requires the Theme Package Page Composition Assignments domain.',
            );
        }

        $assignments = $themePackage->domains()->get($assignmentsDomainId)->configuration();
        if (!$assignments instanceof PageCompositionAssignmentsConfiguration) {
            throw new RuntimeException('Page Composition Assignments domain has an invalid configuration type.');
        }

        $themeBuildPath = $this->themeBuildPathResolver->resolve(
            $this->requiredPath('paths.output'),
            $themePackage->package(),
        );
        $compositionTemplatesByObjectId = $this->resolvePageTemplates(
            $themePackage,
            $assignments,
            $themeBuildPath,
        );

        $demoImport = $themeConfiguration['demo_import'] ?? null;
        if (!is_array($demoImport)) {
            throw new RuntimeException(
                'Development Sync currently obtains its Provisioning Package ID from Theme Package [demo_import.provisioning_package].',
            );
        }

        $provisioningPackageId = $demoImport['provisioning_package'] ?? null;
        if (!is_string($provisioningPackageId) || trim($provisioningPackageId) === '') {
            throw new RuntimeException(
                'Theme Package field [demo_import.provisioning_package] is required for Development Sync.',
            );
        }

        $contentPackagesPath = $this->requiredPath('content.packages_path');
        $provisioningPackagesPath = $this->requiredPath('provisioning.packages_path');

        $contentPackage = $this->loadContentPackage(
            $contentPackagesPath,
            $assignments->contentPackage(),
            $themeConfiguration,
        );
        $provisioningPackage = $this->loadProvisioningPackage(
            $provisioningPackagesPath,
            $provisioningPackageId,
            $contentPackage,
        );

        return $this->exporter->export(
            $contentPackage,
            $provisioningPackage,
            $projectId,
            $blogId,
            $compositionTemplatesByObjectId,
        );
    }

    /**
     * Resolve explicit WordPress Page Template destinations through the
     * existing Page-to-Composition Assignments and Compositions domains.
     * A null value is meaningful: it resets a previously assigned WP template.
     *
     * @return array<string, string|null>
     */
    private function resolvePageTemplates(
        ThemeConfigurationPackage $themePackage,
        PageCompositionAssignmentsConfiguration $assignments,
        string $themeBuildPath,
    ): array {
        $compositions = [];
        $compositionsDomainId = new DomainId('compositions');
        if ($themePackage->domains()->has($compositionsDomainId)) {
            $configuration = $themePackage->domains()->get($compositionsDomainId)->configuration();
            if (!$configuration instanceof CompositionsConfiguration) {
                throw new RuntimeException('Compositions domain has an invalid configuration type.');
            }
            $compositions = $configuration->compositions();
        }

        $templates = [];
        foreach ($assignments->assignments() as $objectId => $compositionId) {
            $composition = $compositions[$compositionId] ?? null;
            if (!is_array($composition)) {
                throw new RuntimeException(sprintf(
                    'Page Composition Assignment for Content Object "%s" references unknown Composition "%s".',
                    $objectId,
                    $compositionId,
                ));
            }

            $pageTemplate = $composition['page_template'] ?? null;
            if ($pageTemplate === null) {
                $templates[$objectId] = null;
                continue;
            }

            $file = is_array($pageTemplate) ? ($pageTemplate['file'] ?? null) : null;
            if (!is_string($file) || trim($file) === '') {
                throw new RuntimeException(sprintf(
                    'Composition "%s" has invalid Page Template metadata.',
                    $compositionId,
                ));
            }

            $this->pageTemplateFileValidator->assertExists($themeBuildPath, $file);
            $templates[$objectId] = $file;
        }

        return $templates;
    }

    private function requiredPath(string $key): string
    {
        $path = $this->configuration->get($key);
        if (!is_string($path) || trim($path) === '') {
            throw new RuntimeException(sprintf('Application configuration field [%s] must be a non-empty path.', $key));
        }

        return $path;
    }

    private function loadContentPackage(
        string $packagesPath,
        string $packageId,
        array $themeConfiguration,
    ): \Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage {
        $matches = [];
        foreach ((new ContentConfigurationPackageDiscovery())->discover($packagesPath) as $candidate) {
            if ($candidate->id()->value() === $packageId) {
                $matches[] = $candidate;
            }
        }

        if (count($matches) !== 1) {
            throw new RuntimeException(sprintf(
                'Expected exactly one Content Configuration Package "%s"; found %d.',
                $packageId,
                count($matches),
            ));
        }

        $discovered = $matches[0];
        ContentPackageFormatVersion::assertSupported($discovered->configuration());

        $build = $themeConfiguration['build'] ?? [];
        $strict = is_array($build) ? ($build['strict'] ?? true) : true;
        if (!is_bool($strict)) {
            throw new InvalidArgumentException('Theme Package field [build.strict] must be bool.');
        }

        return (new ContentConfigurationPackageLoader(
            (new ContentConfigurationDomainRegistryFactory())->create(),
            new ContentConfigurationIntegrityValidator(),
        ))->load($discovered, $strict);
    }

    private function loadProvisioningPackage(
        string $packagesPath,
        string $packageId,
        \Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage $contentPackage,
    ): \Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage {
        $matches = [];
        foreach ((new ProvisioningConfigurationPackageDiscovery())->discover($packagesPath) as $candidate) {
            if ($candidate->id()->value() === $packageId) {
                $matches[] = $candidate;
            }
        }

        if (count($matches) !== 1) {
            throw new RuntimeException(sprintf(
                'Expected exactly one Provisioning Configuration Package "%s"; found %d.',
                $packageId,
                count($matches),
            ));
        }

        return (new ProvisioningConfigurationPackageLoader(
            (new ProvisioningConfigurationDomainRegistryFactory())->create(),
        ))->load($matches[0], $contentPackage);
    }
}
