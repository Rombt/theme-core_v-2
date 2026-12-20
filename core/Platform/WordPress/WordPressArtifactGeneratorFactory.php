<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform\WordPress;
use Rombt\ThemeCore\Artifacts\Assets\AssetArtifactGenerator;
use Rombt\ThemeCore\Artifacts\Assets\AssetContentRenderer;
use Rombt\ThemeCore\Artifacts\Assets\AssetPathResolver;
use Rombt\ThemeCore\Artifacts\Assets\AssetResourceReader;
use Rombt\ThemeCore\Artifacts\Contracts\ArtifactGeneratorInterface;
use Rombt\ThemeCore\Artifacts\Functions\BlockFunctionsArtifactGenerator;
use Rombt\ThemeCore\Artifacts\Functions\BlockFunctionsContentRenderer;
use Rombt\ThemeCore\Artifacts\Functions\ClassicFunctionsArtifactGenerator;
use Rombt\ThemeCore\Artifacts\Functions\ClassicFunctionsContentRenderer;
use Rombt\ThemeCore\Artifacts\Functions\FunctionsPathResolver;
use Rombt\ThemeCore\Artifacts\Templates\BlockTemplateArtifactGenerator;
use Rombt\ThemeCore\Artifacts\Templates\BlockTemplateNodeMaterializer;
use Rombt\ThemeCore\Artifacts\Templates\BlockTemplatePathResolver;
use Rombt\ThemeCore\Artifacts\Templates\BlockTemplateTreeMaterializer;
use Rombt\ThemeCore\Artifacts\Templates\BlockTemplateTreeRenderer;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplateArtifactGenerator;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplateNodeMaterializer;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplatePathResolver;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplateTreeMaterializer;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplateTreeRenderer;
use Rombt\ThemeCore\Artifacts\Templates\PhpParserContentNormalizer;
use Rombt\ThemeCore\Platform\Contracts\PlatformArtifactGeneratorFactoryInterface;
use Rombt\ThemeCore\Platform\PlatformBuildContext;
use Rombt\ThemeCore\Platform\RenderingArchitecture;
use RuntimeException;
final class WordPressArtifactGeneratorFactory implements PlatformArtifactGeneratorFactoryInterface
{
    /** @return list<ArtifactGeneratorInterface> */
    public function create(RenderingArchitecture $architecture, PlatformBuildContext $context): array
    {
        return match ($architecture) {
            RenderingArchitecture::Classic => $this->classicGenerators($context),
            RenderingArchitecture::Block => $this->blockGenerators($context),
        };
    }
    /** @return list<ArtifactGeneratorInterface> */
    private function classicGenerators(PlatformBuildContext $context): array
    {
        $application = $context->application();
        $packagePath = $context->packagePath();
        $resolver = new ClassicTemplatePathResolver();
        $materializer = new ClassicTemplateNodeMaterializer($resolver, $application, $packagePath);
        return [
            new ClassicTemplateArtifactGenerator(
                new ClassicTemplateTreeRenderer(
                    new ClassicTemplateTreeMaterializer($materializer, $application),
                    new PhpParserContentNormalizer($context->configuration()),
                ),
                $materializer,
                $resolver,
                $application,
            ),
            new AssetArtifactGenerator(new AssetResourceReader($application, 'classic', $packagePath), new AssetContentRenderer(), new AssetPathResolver(), 'classic'),
            new ClassicFunctionsArtifactGenerator(new ClassicFunctionsContentRenderer($application, $packagePath), new FunctionsPathResolver(), $application),
            new WordPressDemoContentArtifactGenerator($packagePath, $context->configuration(), 'classic'),
        ];
    }
    /** @return list<ArtifactGeneratorInterface> */
    private function blockGenerators(PlatformBuildContext $context): array
    {
        $application = $context->application();
        $packagePath = $context->packagePath();
        $materializer = new BlockTemplateNodeMaterializer($application, $packagePath);
        return [
            new BlockTemplateArtifactGenerator(
                new BlockTemplateTreeRenderer(new BlockTemplateTreeMaterializer($materializer)),
                $materializer,
                new BlockTemplatePathResolver(),
            ),
            new AssetArtifactGenerator(new AssetResourceReader($application, 'block', $packagePath), new AssetContentRenderer(), new AssetPathResolver(), 'block'),
            new BlockFunctionsArtifactGenerator(new BlockFunctionsContentRenderer($application, $packagePath), new FunctionsPathResolver()),
        ];
    }
}
