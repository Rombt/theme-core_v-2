<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning\DevelopmentSync;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Provisioning\DevelopmentSync\DevelopmentSyncDeclaration;

final class DevelopmentSyncDeclarationTest extends TestCase
{
    public function testBuildsVersionOneDeclarationWithoutConflictPolicy(): void
    {
        $declaration = DevelopmentSyncDeclaration::fromArray([
            'format_version' => 1,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [[
                'id' => 'home',
                'title' => 'Home',
                'content' => '<h1>Home</h1>',
                'slug' => 'home',
                'status' => 'published',
                'parent' => null,
                'template' => 'page-full-width.php',
            ]],
            'media' => [],
        ]);

        self::assertArrayNotHasKey('conflict_policy', $declaration->toArray());
        self::assertSame('lusoria', $declaration->toArray()['project_id']);
        self::assertSame(1, $declaration->toArray()['format_version']);
        self::assertJson($declaration->toJson());
    }

    public function testAcceptsMediaPayloadWithSupportedImageMimeType(): void
    {
        $declaration = DevelopmentSyncDeclaration::fromArray([
            'format_version' => 1,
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
            'format_version' => 1,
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

    public function testRejectsMediaExceedingPerFileSizeLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('maximum file size');

        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 1,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [],
            'media' => [[
                'id' => 'oversized-image',
                'file_name' => 'oversized.jpg',
                'mime_type' => 'image/jpeg',
                'content_base64' => base64_encode(str_repeat('x', DevelopmentSyncDeclaration::MAX_MEDIA_FILE_BYTES + 1)),
            ]],
        ]);
    }

    public function testRejectsUnsupportedContractVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 2,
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
            'status' => 'published',
        ];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate stable identity');
        DevelopmentSyncDeclaration::fromArray([
            'format_version' => 1,
            'project_id' => 'lusoria',
            'blog_id' => 1,
            'pages' => [$page, $page],
            'media' => [],
        ]);
    }

    public function testIgnoresLegacyConflictPolicyField(): void
    {
        $declaration = DevelopmentSyncDeclaration::fromArray([
            'format_version' => 1,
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
            'format_version' => 1,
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
}
