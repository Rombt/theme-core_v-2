<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration\Domains\Compositions;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsValidator;
use RuntimeException;

final class CompositionsValidatorTest extends TestCase
{
    public function testAcceptsValidClassicPageTemplateMetadata(): void
    {
        $domain = new ConfigurationDomain(
            new DomainId('compositions'),
            new CompositionsConfiguration([
                'page-full-width' => [
                    'type' => 'template',
                    'rendering' => 'template',
                    'resource' => 'page/full-width',
                    'page_template' => [
                        'name' => 'Full Width',
                        'file' => 'page-templates/full-width.php',
                    ],
                ],
            ]),
        );

        (new CompositionsValidator())->validate($domain);

        self::assertTrue(true);
    }

    public function testRejectsTraversalInPageTemplateDestination(): void
    {
        $domain = new ConfigurationDomain(
            new DomainId('compositions'),
            new CompositionsConfiguration([
                'page-full-width' => [
                    'type' => 'template',
                    'rendering' => 'template',
                    'resource' => 'page/full-width',
                    'page_template' => [
                        'name' => 'Full Width',
                        'file' => 'page-templates/../../outside.php',
                    ],
                ],
            ]),
        );

        $this->expectException(RuntimeException::class);
        (new CompositionsValidator())->validate($domain);
    }

    public function testRejectsPageTemplateOnNonTemplateComposition(): void
    {
        $domain = new ConfigurationDomain(
            new DomainId('compositions'),
            new CompositionsConfiguration([
                'sidebar' => [
                    'type' => 'layout',
                    'rendering' => 'template-part',
                    'resource' => 'layout/sidebar',
                    'page_template' => [
                        'name' => 'Sidebar',
                        'file' => 'page-templates/sidebar.php',
                    ],
                ],
            ]),
        );

        $this->expectException(RuntimeException::class);
        (new CompositionsValidator())->validate($domain);
    }

    public function testRejectsDuplicatePageTemplateDestinations(): void
    {
        $definition = [
            'type' => 'template',
            'rendering' => 'template',
            'page_template' => [
                'name' => 'Full Width',
                'file' => 'page-templates/full-width.php',
            ],
        ];

        $domain = new ConfigurationDomain(
            new DomainId('compositions'),
            new CompositionsConfiguration([
                'page-one' => $definition,
                'page-two' => $definition,
            ]),
        );

        $this->expectException(RuntimeException::class);
        (new CompositionsValidator())->validate($domain);
    }
}
