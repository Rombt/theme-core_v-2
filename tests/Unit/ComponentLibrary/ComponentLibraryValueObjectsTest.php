<?php

declare(strict_types=1);

namespace Tests\Unit\ComponentLibrary;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ContractVersion;
use Rombt\ThemeCore\ComponentLibrary\Identifier;
use Rombt\ThemeCore\ComponentLibrary\ReadinessStatus;
use Rombt\ThemeCore\ComponentLibrary\ResourceReference;

final class ComponentLibraryValueObjectsTest extends TestCase
{
    public function testParsesSupportedContractVersion(): void
    {
        $version = ContractVersion::fromString('1.0');

        self::assertSame(1, $version->major);
        self::assertSame(0, $version->minor);
        self::assertSame('1.0', $version->value());
        self::assertTrue($version->isSupported());
    }

    public function testRejectsMalformedContractVersions(): void
    {
        foreach (['', '1', '1.', '01.0', '1.00', '1.0.0', 'v1.0', '1.0-beta'] as $value) {
            try {
                ContractVersion::fromString($value);
                self::fail(sprintf('Contract version "%s" should be rejected.', $value));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRejectsWellFormedButUnsupportedContractVersion(): void
    {
        self::assertFalse(ContractVersion::fromString('2.0')->isSupported());
        self::assertFalse(ContractVersion::fromString('1.1')->isSupported());
    }

    public function testAcceptsValidIdentifiers(): void
    {
        foreach (['hero', 'hero-classic', 'site.header', 'layout_2', 'a1.b2-c3_d4'] as $value) {
            self::assertSame($value, Identifier::fromString($value)->value);
        }
    }

    public function testRejectsInvalidIdentifiers(): void
    {
        foreach (['', 'Hero', '1hero', 'hero name', 'hero/', '.hero', 'hero.', 'hero--classic', 'hero__classic'] as $value) {
            try {
                Identifier::fromString($value);
                self::fail(sprintf('Identifier "%s" should be rejected.', $value));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testSupportsEveryDeclaredReadinessStatus(): void
    {
        self::assertSame(
            ['experimental', 'in_progress', 'ready', 'deprecated'],
            array_map(static fn (ReadinessStatus $status): string => $status->value, ReadinessStatus::cases()),
        );
    }

    public function testRejectsUnsafeResourceReferences(): void
    {
        foreach (['', '../outside', 'a/../b', '/absolute', 'C:/outside', "a\\b", 'a//b', './a', 'a/./b'] as $value) {
            try {
                ResourceReference::fromString($value);
                self::fail(sprintf('Resource reference "%s" should be rejected.', $value));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAcceptsResourceReferenceWithNestedSegments(): void
    {
        self::assertSame('components/header/classic', ResourceReference::fromString('components/header/classic')->value);
    }
}
