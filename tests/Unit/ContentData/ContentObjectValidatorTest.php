<?php

declare(strict_types=1);

namespace Tests\Unit\ContentData;

use PHPUnit\Framework\TestCase;
use Tests\Support\Filesystem\FilesystemLink;
use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectValidationException;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectValidator;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;

final class ContentObjectValidatorTest extends TestCase
{
    private string $root;
    private ContentObjectValidator $validator;
    private ContentModelConfiguration $model;
    private FilesystemLink $filesystemLink;

    protected function setUp(): void
    {
        $this->filesystemLink = new FilesystemLink();
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'content-object-validation-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0777, true);
        mkdir($this->root . DIRECTORY_SEPARATOR . 'pages');
        file_put_contents($this->root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'home.html', '<h1>Home</h1>');

        $this->validator = new ContentObjectValidator(FieldTypeRegistry::withBuiltIns());
        $this->model = ContentModelConfiguration::fromArray([
            'content_types' => [
                'page' => [
                    'fields' => [
                        'title' => ['type' => 'string', 'required' => true],
                        'content' => ['type' => 'formatted_content', 'required' => false],
                    ],
                    'relationships' => [
                        'parent' => [
                            'source_type' => 'page',
                            'target_type' => 'page',
                            'cardinality' => 'many-to-one',
                            'required' => false,
                        ],
                        'related_pages' => [
                            'source_type' => 'page',
                            'target_type' => 'page',
                            'cardinality' => 'many-to-many',
                            'required' => false,
                        ],
                    ],
                ],
                'article' => [
                    'fields' => [
                        'title' => ['type' => 'string', 'required' => true],
                    ],
                    'relationships' => [],
                ],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->filesystemLink->removeAll();
        $this->removeDirectory($this->root);
    }

    public function testValidatesFieldsRelationshipsAndFormattedContent(): void
    {
        $result = $this->validator->validate([
            'home' => [
                'object_id' => 'home',
                'content_type' => 'page',
                'fields' => ['title' => 'Home', 'content' => 'pages/home.html'],
                'relationships' => ['parent' => null],
            ],
            'about' => [
                'object_id' => 'about',
                'content_type' => 'page',
                'fields' => ['title' => 'About'],
                'relationships' => ['parent' => 'home'],
            ],
        ], $this->model, $this->root, true);

        self::assertCount(2, $result->objects());
        self::assertSame('pages/home.html', $result->objects()->get('home')->fields()['content']);
        self::assertSame('home', $result->objects()->get('about')->relationships()['parent']);
        self::assertSame([], $result->warnings());
    }

    public function testCollectsMultipleErrorsWithinOneObject(): void
    {
        try {
            $this->validator->validate([
                'home' => [
                    'object_id' => 'home',
                    'content_type' => 'page',
                    'fields' => ['unexpected' => 'value'],
                    'relationships' => ['unknown' => 'other'],
                    'extra' => true,
                ],
            ], $this->model, $this->root, true);
            self::fail('Expected ContentObjectValidationException.');
        } catch (ContentObjectValidationException $exception) {
            self::assertGreaterThanOrEqual(4, count($exception->errors()));
            self::assertStringContainsString('unsupported key "extra"', implode("\n", $exception->errors()));
            self::assertStringContainsString('missing required field "title"', implode("\n", $exception->errors()));
        }
    }

    public function testRejectsDuplicateObjectIdsEvenWhenFirstObjectHasUnknownType(): void
    {
        $this->expectException(ContentObjectValidationException::class);
        $this->expectExceptionMessage('Duplicate Content Object ID "same"');

        $this->validator->validate([
            'first' => [
                'object_id' => 'same',
                'content_type' => 'unknown',
                'fields' => [],
                'relationships' => [],
            ],
            'second' => [
                'object_id' => 'same',
                'content_type' => 'page',
                'fields' => ['title' => 'Page'],
                'relationships' => [],
            ],
        ], $this->model, $this->root, true);
    }

    public function testRequiresAllFourTopLevelObjectKeys(): void
    {
        $this->expectException(ContentObjectValidationException::class);
        $this->expectExceptionMessage('is missing required key "relationships"');

        $this->validator->validate([
            'home' => [
                'object_id' => 'home',
                'content_type' => 'page',
                'fields' => ['title' => 'Home'],
            ],
        ], $this->model, $this->root, true);
    }

    public function testRejectsMissingRelationshipTarget(): void
    {
        $this->expectException(ContentObjectValidationException::class);
        $this->expectExceptionMessage('references missing Content Object "missing"');

        $this->validator->validate([
            'home' => [
                'object_id' => 'home',
                'content_type' => 'page',
                'fields' => ['title' => 'Home'],
                'relationships' => ['parent' => 'missing'],
            ],
        ], $this->model, $this->root, true);
    }

    public function testValidatesManyToManyRelationshipCollection(): void
    {
        $result = $this->validator->validate([
            'home' => [
                'object_id' => 'home',
                'content_type' => 'page',
                'fields' => ['title' => 'Home'],
                'relationships' => ['related_pages' => ['about']],
            ],
            'about' => [
                'object_id' => 'about',
                'content_type' => 'page',
                'fields' => ['title' => 'About'],
                'relationships' => [],
            ],
        ], $this->model, $this->root, true);

        self::assertSame(['about'], $result->objects()->get('home')->relationships()['related_pages']);
    }

    public function testRejectsRelationshipTargetWithWrongContentType(): void
    {
        $this->expectException(ContentObjectValidationException::class);
        $this->expectExceptionMessage('expected "page"');

        $this->validator->validate([
            'home' => [
                'object_id' => 'home',
                'content_type' => 'page',
                'fields' => ['title' => 'Home'],
                'relationships' => ['parent' => 'story'],
            ],
            'story' => [
                'object_id' => 'story',
                'content_type' => 'article',
                'fields' => ['title' => 'Story'],
                'relationships' => [],
            ],
        ], $this->model, $this->root, true);
    }

    public function testRejectsParentCycles(): void
    {
        $this->expectException(ContentObjectValidationException::class);
        $this->expectExceptionMessage('Page parent Relationship contains a cycle');

        $this->validator->validate([
            'home' => [
                'object_id' => 'home',
                'content_type' => 'page',
                'fields' => ['title' => 'Home'],
                'relationships' => ['parent' => 'about'],
            ],
            'about' => [
                'object_id' => 'about',
                'content_type' => 'page',
                'fields' => ['title' => 'About'],
                'relationships' => ['parent' => 'home'],
            ],
        ], $this->model, $this->root, true);
    }

    public function testMissingFormattedContentIsWarningInNonStrictMode(): void
    {
        $result = $this->validator->validate([
            'home' => [
                'object_id' => 'home',
                'content_type' => 'page',
                'fields' => ['title' => 'Home', 'content' => 'pages/missing.html'],
                'relationships' => [],
            ],
        ], $this->model, $this->root, false);

        self::assertCount(1, $result->warnings());
        self::assertSame(DiagnosticLevel::WARNING, $result->warnings()[0]->level());
        self::assertSame('home', $result->warnings()[0]->context()->get('object_id'));
    }

    public function testMissingFormattedContentIsErrorInStrictMode(): void
    {
        $this->expectException(ContentObjectValidationException::class);
        $this->expectExceptionMessage('missing or unreadable HTML resource');

        $this->validator->validate([
            'home' => [
                'object_id' => 'home',
                'content_type' => 'page',
                'fields' => ['title' => 'Home', 'content' => 'pages/missing.html'],
                'relationships' => [],
            ],
        ], $this->model, $this->root, true);
    }

    public function testRejectsFormattedContentSymlinkOutsideResourceRoot(): void
    {
        $outside = $this->root . '-outside.html';
        file_put_contents($outside, '<p>outside</p>');
        $link = $this->root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'outside.html';

        if (!$this->filesystemLink->createFileSymlink($outside, $link)) {
            @unlink($outside);
            self::markTestSkipped(
                'Unable to create a file symlink in this environment. '
                . ($this->filesystemLink->lastFailure() ?? ''),
            );
        }

        try {
            $this->expectException(ContentObjectValidationException::class);
            $this->expectExceptionMessage('resolves outside');
            $this->validator->validate([
                'home' => [
                    'object_id' => 'home',
                    'content_type' => 'page',
                    'fields' => ['title' => 'Home', 'content' => 'pages/outside.html'],
                    'relationships' => [],
                ],
            ], $this->model, $this->root, false);
        } finally {
            $this->filesystemLink->removeAll();
            @unlink($outside);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            if (is_link($path)) {
                is_dir($path) ? @rmdir($path) : @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        rmdir($directory);
    }
}
