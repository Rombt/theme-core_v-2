<?php

declare(strict_types=1);

namespace Tests\Unit\Artifacts\Templates;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplatePathResolver;

final class ClassicTemplatePathResolverTest extends TestCase
{
    public function testPreservesExistingTemplateDestinations(): void
    {
        $resolver = new ClassicTemplatePathResolver();

        self::assertSame('index.php', $resolver->templateDestination('index'));
        self::assertSame('header.php', $resolver->templateDestination('header'));
        self::assertSame('header.php', $resolver->templateDestination('site-header', null, 'header'));
        self::assertSame('footer.php', $resolver->templateDestination('site-footer', null, 'footer'));
        self::assertSame('sidebar.php', $resolver->templateDestination('primary-sidebar', null, 'sidebar'));
        self::assertSame('custom-header.php', $resolver->templateDestination('custom-header', null, 'template'));
    }

    public function testUsesExplicitPageTemplateDestination(): void
    {
        $resolver = new ClassicTemplatePathResolver();

        self::assertSame(
            'page-templates/full-width.php',
            $resolver->templateDestination('page-full-width', 'page-templates/full-width.php'),
        );

        self::assertSame(
            'page-templates/archive/with-sidebar.php',
            $resolver->templateDestination('page-with-sidebar', 'page-templates/archive/with-sidebar.php'),
        );

        self::assertSame(
            'template-parts/layout/page/hero.php',
            $resolver->templatePartDestination('layout', 'page/hero'),
        );

        self::assertSame(
            'template-parts/layout/page/hero',
            $resolver->templatePartSlug('layout', 'page/hero'),
        );
    }

    public function testUsesExplicitTemplatePartDestinationForFileAndSlug(): void
    {
        $resolver = new ClassicTemplatePathResolver();

        self::assertSame(
            'template-parts/layout/tlx-row.php',
            $resolver->templatePartDestinationFromConfiguration(
                'layout',
                'sections/tlx-row',
                'template-parts/layout/tlx-row.php',
            ),
        );

        self::assertSame(
            'template-parts/layout/tlx-row',
            $resolver->templatePartSlugFromDestination(
                'template-parts/layout/tlx-row.php',
            ),
        );
    }

    public function testRejectsUnsafeTemplatePartDestinations(): void
    {
        $resolver = new ClassicTemplatePathResolver();

        foreach ([
            '../outside.php',
            'template-parts/../../outside.php',
            '/template-parts/row.php',
            'template-parts\\row.php',
            'template-parts/row.html',
            'template-parts//row.php',
        ] as $destination) {
            try {
                $resolver->validateTemplatePartDestination($destination);
                self::fail(sprintf('Expected destination "%s" to be rejected.', $destination));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testCreatesStableDistinctDestinationsForTemplatePartInstances(): void
    {
        $resolver = new ClassicTemplatePathResolver();

        $first = $resolver->templatePartInstanceDestination(
            'layout',
            'header',
            ['header', 'full-width'],
        );
        $same = $resolver->templatePartInstanceDestination(
            'layout',
            'header',
            ['header', 'full-width'],
        );
        $different = $resolver->templatePartInstanceDestination(
            'layout',
            'header',
            ['header', 'sidebar'],
        );

        self::assertSame($first, $same);
        self::assertNotSame($first, $different);
        self::assertStringStartsWith('template-parts/layout/instances/', $first);
        self::assertStringEndsWith('.php', $first);
        self::assertSame(
            substr($first, 0, -4),
            $resolver->templatePartSlugFromDestination($first),
        );
    }

    public function testResolvesWordPressSpecialRenderingDestinations(): void
    {
        $resolver = new ClassicTemplatePathResolver();

        self::assertSame('searchform.php', $resolver->specialRenderingDestination('search-form'));
        self::assertSame('comments.php', $resolver->specialRenderingDestination('comments'));
    }

    public function testRejectsUnsafePageTemplateDestinations(): void
    {
        $resolver = new ClassicTemplatePathResolver();

        foreach ([
            '../full-width.php',
            'page-templates/../../outside.php',
            '/page-templates/full-width.php',
            'page-templates\\full-width.php',
            'templates/full-width.php',
            'page-templates/full-width.html',
        ] as $destination) {
            try {
                $resolver->pageTemplateDestination($destination);
                self::fail(sprintf('Expected destination "%s" to be rejected.', $destination));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
