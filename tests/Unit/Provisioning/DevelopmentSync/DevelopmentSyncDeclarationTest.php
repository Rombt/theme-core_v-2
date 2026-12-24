<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning\DevelopmentSync;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Provisioning\DevelopmentSync\DevelopmentSyncDeclaration;

final class DevelopmentSyncDeclarationTest extends TestCase
{
    public function testBuildsVersionTwoDeclarationWithoutConflictPolicy(): void
    {
        $declaration = DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [[
                'id' => 'home',
                'title' => 'Home',
                'content' => '<h1>Home</h1>',
                'slug' => 'home',
                'status' => 'publish',
                'parent' => null,
                'template' => 'page-full-width.php',
            ]],
            'media' => [],
        ]);

        self::assertArrayNotHasKey('conflict_policy', $declaration->toArray());
        self::assertSame('lusoria', $declaration->toArray()['project_id']);
        self::assertSame(2, $declaration->toArray()['format_version']);
        self::assertJson($declaration->toJson());
    }

    public function testAcceptsMediaPayloadWithSupportedImageMimeType(): void
    {
        $declaration = DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [],
            'media' => [[
                'id' => 'hero-image',
                'file_name' => 'hero.webp',
                'mime_type' => 'image/webp',
                'content_base64' => base64_encode('image-bytes'),
                'alt' => 'Hero',
            ]],
        ]);

        self::assertCount(1, $declaration->media);
    }


    public function testRejectsInvalidMediaBase64(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [],
            'media' => [[
                'id' => 'hero-image',
                'file_name' => 'hero.jpg',
                'mime_type' => 'image/jpeg',
                'content_base64' => 'not-base64!',
            ]],
        ]);
    }

    public function testRejectsMediaPayloadExceedingAggregateSizeLimit(): void
    {
        $maximumFile = str_repeat('x', DevelopmentSyncDeclaration::MAX_MEDIA_FILE_BYTES);
        $encodedFile = base64_encode($maximumFile);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('maximum total size');

        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [],
            'media' => [
                ['id' => 'first', 'file_name' => 'first.jpg', 'mime_type' => 'image/jpeg', 'content_base64' => $encodedFile],
                ['id' => 'second', 'file_name' => 'second.jpg', 'mime_type' => 'image/jpeg', 'content_base64' => $encodedFile],
                ['id' => 'third', 'file_name' => 'third.jpg', 'mime_type' => 'image/jpeg', 'content_base64' => base64_encode('x')],
            ],
        ]);
    }

    public function testRejectsUnsupportedContractVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 1,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [],
            'media' => [],
        ]);
    }

    public function testRejectsDuplicatePageIdentity(): void
    {
        $page = [
            'id' => 'home',
            'title' => 'Home',
            'content' => '',
            'slug' => 'home',
            'status' => 'publish',
            'template' => null,
        ];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate stable identity');
        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [$page, $page],
            'media' => [],
        ]);
    }

    public function testRejectsPageWithoutExplicitTemplateField(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('template is required');

        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [[
                'id' => 'home',
                'title' => 'Home',
                'content' => '',
                'slug' => 'home',
                'status' => 'publish',
            ]],
            'media' => [],
        ]);
    }

    public function testIgnoresLegacyConflictPolicyField(): void
    {
        $declaration = DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'conflict_policy' => 'report',
            'pages' => [],
            'media' => [],
        ]);

        self::assertArrayNotHasKey('conflict_policy', $declaration->toArray());
    }

    public function testRejectsUnsupportedMediaMimeType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [],
            'media' => [[
                'id' => 'script',
                'file_name' => 'script.svg',
                'mime_type' => 'image/svg+xml',
                'content_base64' => base64_encode('<svg/>'),
            ]],
        ]);
    }

    public function testAcceptsBuiltInWordPressPageStatuses(): void
    {
        foreach (['publish', 'future', 'draft', 'pending', 'private'] as $status) {
            $declaration = DevelopmentSyncDeclaration::fromArray([
                'format_version' => 2,
                'project_id' => 'lusoria',
                'blog_id' => 1,
                'pages' => [[
                    'id' => 'page-' . $status,
                    'title' => 'Page',
                    'content' => '',
                    'slug' => 'page-' . $status,
                    'status' => $status,
                    'template' => null,
                ]],
                'media' => [],
            ]);

            self::assertSame($status, $declaration->pages[0]['status']);
        }
    }

    public function testRejectsLegacyAbstractPageStatuses(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid slug or status');

        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [[
                'id' => 'legacy-page',
                'title' => 'Legacy page',
                'content' => '',
                'slug' => 'legacy-page',
                'status' => 'published',
                'template' => null,
            ]],
            'media' => [],
        ]);
    }

}
