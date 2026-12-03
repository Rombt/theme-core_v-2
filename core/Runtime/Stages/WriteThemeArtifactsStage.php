<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Runtime\Stages;

use RuntimeException;
use Throwable;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\ArtifactCollection;
use Rombt\ThemeCore\Artifacts\FileArtifactWriter;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Contracts\StageInterface;
use Rombt\ThemeCore\Runtime\Result\StageResult;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\ThemeConfiguration\ThemeArchitecture;

final class WriteThemeArtifactsStage implements StageInterface
{
    public function __construct(
        private readonly ConfigurationInterface $configuration,
    ) {
    }

    public function execute(
        ExecutionContext $context,
        Application $app,
    ): StageResult {
        try {
            $app->getContext()->get(ApplicationContextKeys::LOGGER);

            $outputPath = $this->configuration->get('paths.output');

            if (!is_string($outputPath) || $outputPath === '') {
                throw new RuntimeException('Build path is not configured.');
            }

            $session = $context->session();
            $package = $session->package();
            $architecture = ThemeArchitecture::fromPackage($package)->value;
            $themeArtifacts = new ArtifactCollection();
            $destinations = [];

            foreach ($session->artifacts() as $artifact) {
                $artifactArchitecture = $artifact->metadata()['architecture'] ?? null;

                if (
                    $artifactArchitecture === 'shared'
                    || $artifactArchitecture === $architecture
                ) {
                    $destinationKey = strtolower(str_replace(chr(92), '/', $artifact->destination()));

                    if (isset($destinations[$destinationKey])) {
                        throw new RuntimeException(sprintf(
                            'Artifact destination collision at "%s" between "%s" and "%s".',
                            $artifact->destination(),
                            $destinations[$destinationKey],
                            $artifact->id()->value(),
                        ));
                    }

                    $destinations[$destinationKey] = $artifact->id()->value();
                    $themeArtifacts->add($artifact);
                    continue;
                }

                if (in_array($artifactArchitecture, ['classic', 'block'], true)) {
                    continue;
                }

                throw new RuntimeException(sprintf(
                    'Artifact "%s" does not define a supported architecture.',
                    $artifact->id()->value(),
                ));
            }

            $themeDirectory = sprintf(
                '%s-%s',
                $package->id()->value(),
                $architecture,
            );

            $themePath = rtrim($outputPath, '/\\')
                . DIRECTORY_SEPARATOR
                . $themeDirectory;

            (new FileArtifactWriter($themePath))->write($themeArtifacts);

            $session->setResource(
                SessionKeys::THEME_BUILD_PATHS,
                [$themePath],
            );

            return new StageResult(success: true);
        } catch (Throwable $e) {
            return new StageResult(
                success: false,
                error: $e,
            );
        }
    }
}
