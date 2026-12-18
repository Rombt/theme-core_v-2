<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Tests\Unit\ContentData;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageFormatVersion;

final class ContentPackageFormatVersionTest extends TestCase
{
    public function testAcceptsCurrentFormatVersion(): void
    {
        ContentPackageFormatVersion::assertSupported(['format_version' => 1]);
        self::assertTrue(true);
    }

    public function testRejectsMissingAndUnsupportedVersions(): void
    {
        foreach ([[], ['format_version' => '1'], ['format_version' => 2]] as $configuration) {
            try {
                ContentPackageFormatVersion::assertSupported($configuration);
                self::fail('Expected unsupported format version to be rejected.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
