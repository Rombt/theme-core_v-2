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
            'layout/page/hero',
            $resolver->templatePartSlug('layout', 'page/hero'),
        );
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
