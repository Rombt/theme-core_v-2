<?php

declare(strict_types=1);

namespace Tests\Unit\ContentData\FieldTypes;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\FieldTypes\Contracts\FieldTypeInterface;
use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;
use RuntimeException;

final class FieldTypeRegistryTest extends TestCase
{
    public function testResolvesRegisteredFieldType(): void
    {
        $type = new TestFieldType('text');
        $registry = new FieldTypeRegistry([$type]);

        self::assertSame($type, $registry->get('text'));
        self::assertTrue($registry->has('text'));
    }

    public function testRejectsDuplicateIds(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Field Type "text" is already registered.');

        new FieldTypeRegistry([new TestFieldType('text'), new TestFieldType('text')]);
    }

    public function testRejectsInvalidIds(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FieldTypeRegistry([new TestFieldType('Invalid ID')]);
    }

    public function testThrowsWhenTypeIsNotRegistered(): void
    {
        $this->expectException(RuntimeException::class);
        (new FieldTypeRegistry())->get('missing');
    }
}

final readonly class TestFieldType implements FieldTypeInterface
{
    public function __construct(private string $identifier) {}
    public function id(): string { return $this->identifier; }
    public function normalize(mixed $value): mixed { return $value; }
    public function validate(mixed $value): void {}
    public function validateConstraints(array $constraints): void {}
}
