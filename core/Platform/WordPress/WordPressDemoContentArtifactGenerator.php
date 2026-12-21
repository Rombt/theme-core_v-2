<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Platform\WordPress;

use RuntimeException;
use Rombt\ThemeCore\Artifacts\Artifact;
use Rombt\ThemeCore\Artifacts\ArtifactId;
use Rombt\ThemeCore\Artifacts\ArtifactType;
use Rombt\ThemeCore\Artifacts\Contracts\ArtifactCollectionInterface;
use Rombt\ThemeCore\Artifacts\Contracts\ArtifactGeneratorInterface;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\Platform\RenderingArchitecture;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage;
use Rombt\ThemeCore\Runtime\Session\BuildSession;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\ThemeConfiguration\ResourcePackagePathResolver;
use Rombt\ThemeCore\ThemeIR\ThemeIR;

final readonly class WordPressDemoContentArtifactGenerator implements ArtifactGeneratorInterface
{
    public function __construct(
        private string $packagePath,
        private ConfigurationInterface $configuration,
        private string $architecture,
    ) {
    }

    public function source(): string
    {
        return BuildSession::class;
    }

    public function generate(object $source, ArtifactCollectionInterface $artifacts): void
    {
        if (!$source instanceof BuildSession) {
            return;
        }

        $demoConfiguration = $source->package()->configuration()['demo_import'] ?? null;
        if (!is_array($demoConfiguration)) {
            return;
        }
        if (array_diff(array_keys($demoConfiguration), ['provisioning_package', 'name', 'menu']) !== []) {
            throw new RuntimeException('Theme package field [demo_import] contains unsupported configuration keys.');
        }

        if ($this->architecture !== RenderingArchitecture::Classic->value) {
            throw new RuntimeException('WordPress Demo Content Import currently supports the Classic architecture only.');
        }

        $contentPackage = $source->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE);
        $provisioningPackage = $source->getResource(SessionKeys::PROVISIONING_CONFIGURATION_PACKAGE);
        $themeIr = $source->getResource(SessionKeys::THEME_IR);

        if (!$contentPackage instanceof ContentConfigurationPackage) {
            throw new RuntimeException('Content Configuration Package is unavailable for WordPress demo import generation.');
        }
        if (!$provisioningPackage instanceof ProvisioningConfigurationPackage) {
            throw new RuntimeException('Provisioning Configuration Package is unavailable for WordPress demo import generation.');
        }
        if (!$themeIr instanceof ThemeIR) {
            throw new RuntimeException('Theme IR is unavailable for WordPress demo import generation.');
        }

        $resourcePackageSetting = $this->configuration->get('theme.resource_package');
        if (!is_string($resourcePackageSetting) || trim($resourcePackageSetting) === '') {
            throw new RuntimeException('Configuration field [theme.resource_package] is required for WordPress demo media resolution.');
        }

        $resourcePackage = (new ResourcePackagePathResolver())->resolve($this->packagePath, $resourcePackageSetting);
        $resourcePackagePrefix = basename(str_replace('\\', '/', rtrim($resourcePackageSetting, '/\\')));
        if ($resourcePackagePrefix === '' || $resourcePackagePrefix === '.' || $resourcePackagePrefix === '/') {
            throw new RuntimeException('Theme resource package must have a relative directory name for Content HTML asset references.');
        }

        $themeConfiguration = $source->package()->configuration();
        $siteName = $themeConfiguration['name'] ?? $source->package()->id()->value();
        if (!is_string($siteName) || trim($siteName) === '') {
            $siteName = $source->package()->id()->value();
        }
        $textDomain = $themeConfiguration['text_domain'] ?? $source->package()->id()->value();
        if (!is_string($textDomain) || trim($textDomain) === '') {
            $textDomain = $source->package()->id()->value();
        }

        $package = (new DemoImport\WordPressDemoContentPackageGenerator())->generate(
            $contentPackage,
            $provisioningPackage,
            $themeIr,
            $source->package()->id()->value(),
            $resourcePackage,
            $resourcePackagePrefix,
            $this->architecture,
            $siteName,
            $textDomain,
            $demoConfiguration,
        );

        $artifacts->add(new Artifact(
            new ArtifactId('wordpress:demo-content:wxr'),
            ArtifactType::FILE,
            'ocdi/demo-content.xml',
            $package['xml'],
            [
                'architecture' => RenderingArchitecture::Classic->value,
                'role' => 'demo-content-import',
                'format' => 'wxr',
            ],
        ));

        foreach ($package['media_files'] as $mediaFile) {
            $artifacts->add(new Artifact(
                new ArtifactId('wordpress:demo-content:media:' . $mediaFile['id']),
                ArtifactType::FILE,
                $mediaFile['path'],
                $mediaFile['content'],
                [
                    'architecture' => RenderingArchitecture::Classic->value,
                    'role' => 'demo-content-media',
                    'media_id' => $mediaFile['id'],
                ],
            ));
        }

        $artifacts->add(new Artifact(
            new ArtifactId('wordpress:demo-content:ocdi-integration'),
            ArtifactType::FILE,
            'ocdi/ocdi-integration.php',
            $package['integration'],
            [
                'architecture' => RenderingArchitecture::Classic->value,
                'role' => 'demo-content-import-integration',
            ],
        ));
    }
}
