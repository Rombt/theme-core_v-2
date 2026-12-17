<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration\Domains\ContentModel;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelValidator;

final class ContentModelValidatorTest extends TestCase
{
    public function testAcceptsPageContentTypeWithFieldsAndOwnedRelationships(): void
    {
        $this->validate([
            'content_types' => [
                'page' => [
                    'fields' => [
                        'title' => ['type' => 'string', 'required' => true, 'constraints' => ['min_length' => 1]],
                        'content' => ['type' => 'formatted_content', 'required' => false],
                    ],
                    'relationships' => [
                        'parent' => [
                            'source_type' => 'page',
                            'target_type' => 'page',
                            'cardinality' => 'many-to-one',
                            'required' => false,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertTrue(true);
    }

    public function testRejectsUnknownFieldType(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->validate([
            'content_types' => ['page' => ['fields' => ['title' => ['type' => 'unknown']]]],
        ]);
    }

    public function testRejectsRelationshipToUnknownType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validate([
            'content_types' => [
                'page' => [
                    'fields' => [],
                    'relationships' => [
                        'parent' => ['source_type' => 'page', 'target_type' => 'missing', 'cardinality' => 'many-to-one'],
                    ],
                ],
            ],
        ]);
    }

    public function testRejectsRelationshipWhoseSourceDoesNotMatchOwningType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validate([
            'content_types' => [
                'page' => [
                    'relationships' => [
                        'parent' => ['source_type' => 'other', 'target_type' => 'page', 'cardinality' => 'many-to-one'],
                    ],
                ],
            ],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function validate(array $data): void
    {
        $configuration = ContentModelConfiguration::fromArray($data);
        (new ContentModelValidator(FieldTypeRegistry::withBuiltIns()))
            ->validate(new ConfigurationDomain(new DomainId('content-model'), $configuration));
    }
}
