<?php

declare(strict_types=1);

namespace Tests\Unit\Artifacts\Styles;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Artifacts\Styles\StyleCssContentRenderer;
use Rombt\ThemeCore\ThemeConfiguration\DiscoveredPackage;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\Platform\RenderingArchitecture;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;
use Rombt\ThemeCore\ThemeConfiguration\ThemePackageRegistration;

final class StyleCssContentRendererTest extends TestCase
{
    public function testRendersThemeHeaderAndOmitsEmptyOptionalFields(): void
    {
        $renderer = new StyleCssContentRenderer();

        self::assertSame(
            "/*\n"
            . "Theme Name: Lusoria Classic\n"
            . "Description: Premium WordPress theme for digital agencies and creative studios.\n"
            . "Version: 1.0.0\n"
            . "Author: Rombt\n"
            . "Text Domain: lusoria\n"
            . "*/\n",
            $renderer->render(
                $this->package([
                    'name' => ' Lusoria ',
                    'description' => 'Premium WordPress theme for digital agencies and creative studios.',
                    'version' => '1.0.0',
                    'author' => 'Rombt',
                    'author_uri' => '',
                    'theme_uri' => null,
                    'text_domain' => 'lusoria',
                ]),
                RenderingArchitecture::Classic,
            ),
        );
    }

    public function testAppendsBlockArchitectureToThemeName(): void
    {
        self::assertStringContainsString(
            "Theme Name: Lusoria Block\n",
            (new StyleCssContentRenderer())->render(
                $this->package(['name' => 'Lusoria']),
                RenderingArchitecture::Block,
            ),
        );
    }

    public function testRequiresThemeName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Theme package field [name] is required');

        (new StyleCssContentRenderer())->render(
            $this->package(['name' => ' ']),
            RenderingArchitecture::Classic,
        );
    }

    public function testRejectsMetadataValuesContainingLineBreaks(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not contain line breaks');

        (new StyleCssContentRenderer())->render(
            $this->package(['name' => "Lusoria\nInjected: value"]),
            RenderingArchitecture::Classic,
        );
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function package(array $configuration): ThemeConfigurationPackage
    {
        $discoveredPackage = new DiscoveredPackage(
            new PackageId('lusoria'),
            $configuration,
            '/packages/lusoria',
        );

        return new ThemeConfigurationPackage(
            new ThemePackageRegistration($discoveredPackage),
            new DomainCollection(),
        );
    }
}
