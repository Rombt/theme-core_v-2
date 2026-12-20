<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\WordPress;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Platform\WordPress\DemoImport\WordPressWxrGenerator;

final class WordPressWxrGeneratorTest extends TestCase
{
    public function testGeneratesDeterministicWxrWithPagesTemplatesAndAttachments(): void
    {
        $generator = new WordPressWxrGenerator();
        $pages = [
            [
                'id' => 1001,
                'object_id' => 'home',
                'slug' => 'home',
                'status' => 'publish',
                'title' => 'Home & Welcome',
                'content' => '<p>Welcome</p>',
                'parent_id' => 0,
                'template' => 'page-templates/home.php',
            ],
        ];
        $attachments = [
            [
                'id' => 2001,
                'path' => 'assets/images/test_1.jpg',
                'mime_type' => 'image/jpeg',
                'title' => 'test_1',
            ],
        ];

        $first = $generator->generate('fixture-content', 'Fixture Demo', $pages, $attachments);
        $second = $generator->generate('fixture-content', 'Fixture Demo', $pages, $attachments);

        self::assertSame($first, $second);
        self::assertStringContainsString('<wp:post_type>attachment</wp:post_type>', $first);
        self::assertStringContainsString('<wp:post_mime_type>image/jpeg</wp:post_mime_type>', $first);
        self::assertStringContainsString('__THEME_CORE_THEME_ASSET_BASE_URL__/assets/images/test_1.jpg', $first);
        self::assertStringContainsString('<wp:status>publish</wp:status>', $first);
        self::assertStringContainsString('<wp:meta_key>_wp_page_template</wp:meta_key>', $first);
        self::assertStringContainsString('<wp:meta_value><![CDATA[page-templates/home.php]]></wp:meta_value>', $first);
        self::assertStringContainsString('<title><![CDATA[Home & Welcome]]></title>', $first);
    }

    public function testSerializesParentFirstPageHierarchy(): void
    {
        $xml = (new WordPressWxrGenerator())->generate('fixture-content', 'Fixture', [
            [
                'id' => 1001,
                'object_id' => 'parent',
                'slug' => 'parent',
                'status' => 'publish',
                'title' => 'Parent',
                'content' => '<p>Parent</p>',
                'parent_id' => 0,
                'template' => 'page.php',
            ],
            [
                'id' => 1002,
                'object_id' => 'child',
                'slug' => 'child',
                'status' => 'draft',
                'title' => 'Child',
                'content' => '<p>Child</p>',
                'parent_id' => 1001,
                'template' => 'page.php',
            ],
        ], []);

        self::assertLessThan(
            strpos($xml, '<wp:post_id>1002</wp:post_id>'),
            strpos($xml, '<wp:post_id>1001</wp:post_id>'),
        );
        self::assertStringContainsString('<wp:post_parent>1001</wp:post_parent>', $xml);
    }

    public function testEscapesCdataTerminatorInsidePageContent(): void
    {
        $xml = (new WordPressWxrGenerator())->generate('fixture-content', 'Fixture', [[
            'id' => 1001,
            'object_id' => 'about',
            'slug' => 'about',
            'status' => 'draft',
            'title' => 'About',
            'content' => '<p>Before ]]> after</p>',
            'parent_id' => 0,
            'template' => 'page.php',
        ]], []);

        self::assertStringContainsString('<![CDATA[<p>Before ]]]]><![CDATA[> after</p>]]>', $xml);
        self::assertStringNotContainsString('_wp_page_template', $xml);
    }
}
