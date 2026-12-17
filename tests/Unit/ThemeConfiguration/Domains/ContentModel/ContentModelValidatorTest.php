<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration\Domains\ContentModel;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\FieldTypes\Contracts\FieldTypeInterface;
use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelValidator;

final class ContentModelValidatorTest extends TestCase
{
    public function testAcceptsContentTypesFieldsAndRelationships(): void
    {
        $this->validate([
            'content_types' => [
                'page' => ['fields' => ['title' => ['type' => 'text', 'required' => true]]],
            ],
            'relationships' => [
                'parent' => [
                    'source_type' => 'page',
                    'target_type' => 'page',
                    'cardinality' => 'many-to-one',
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
            'relationships' => [],
        ]);
    }

    public function testRejectsRelationshipToUnknownType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validate([
            'content_types' => ['page' => ['fields' => []]],
            'relationships' => [
                'parent' => ['source_type' => 'page', 'target_type' => 'missing', 'cardinality' => 'many-to-one'],
            ],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function validate(array $data): void
    {
        $configuration = ContentModelConfiguration::fromArray($data);
        (new ContentModelValidator(new FieldTypeRegistry([new TestTextFieldType()])))
            ->validate(new ConfigurationDomain(new DomainId('content-model'), $configuration));
    }
}

final readonly class TestTextFieldType implements FieldTypeInterface
{
    public function id(): string { return 'text'; }
    public function normalize(mixed $value): mixed { return $value; }
    public function validate(mixed $value): void {}
    public function validateConstraints(array $constraints): void {}
}
