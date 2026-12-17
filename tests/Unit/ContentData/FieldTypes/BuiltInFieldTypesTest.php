<?php

declare(strict_types=1);

namespace Tests\Unit\ContentData\FieldTypes;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\FieldTypes\FieldTypeRegistry;

final class BuiltInFieldTypesTest extends TestCase
{
    public function testStringFieldTypeRejectsBlankValues(): void
    {
        $type = FieldTypeRegistry::withBuiltIns()->get('string');

        $this->expectException(InvalidArgumentException::class);
        $type->validate("   ");
    }

    public function testStringFieldTypeAcceptsNonBlankValues(): void
    {
        FieldTypeRegistry::withBuiltIns()->get('string')->validate('Page title');
        self::assertTrue(true);
    }

    public function testStringFieldTypeRejectsConstraints(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FieldTypeRegistry::withBuiltIns()->get('string')->validateConstraints(['min_length' => 1]);
    }

    public function testFormattedContentRequiresRelativeHtmlPath(): void
    {
        $type = FieldTypeRegistry::withBuiltIns()->get('formatted_content');

        $type->validate('pages/about.html');

        foreach (['', '  ', '/pages/about.html', '../about.html', 'pages\\about.html', 'pages/about.txt'] as $path) {
            try {
                $type->validate($path);
                self::fail(sprintf('Expected path "%s" to be rejected.', $path));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testFormattedContentRejectsConstraints(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FieldTypeRegistry::withBuiltIns()->get('formatted_content')->validateConstraints(['max_length' => 10]);
    }
}
