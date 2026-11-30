<?php

declare(strict_types=1);

namespace Tests\Unit\Configuration\ValueObject;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Configuration\ValueObject\OutputPath;

final class OutputPathTest extends TestCase
{
    public function testDetectResolvesRelativePathsAgainstProjectRoot(): void
    {
        $resolved = OutputPath::detect('config/themes')->resolve(
            'F:/web/theme-core_v2',
        );

        self::assertSame(
            'F:/web/theme-core_v2' . DIRECTORY_SEPARATOR . 'config/themes',
            $resolved,
        );
    }

    public function testDetectPreservesAbsoluteWindowsPathsWithForwardSlashes(): void
    {
        $path = 'F:/projects/lusoria';

        self::assertSame(
            $path,
            OutputPath::detect($path)->resolve('F:/web/theme-core_v2'),
        );
    }

    public function testDetectPreservesAbsoluteWindowsPathsWithBackslashes(): void
    {
        $path = 'F:\\projects\\lusoria';

        self::assertSame(
            $path,
            OutputPath::detect($path)->resolve('F:\\web\\theme-core_v2'),
        );
    }

    public function testDetectPreservesAbsoluteUnixPaths(): void
    {
        $path = '/var/www/theme-packages';

        self::assertSame(
            $path,
            OutputPath::detect($path)->resolve('/opt/theme-core'),
        );
    }

    public function testDetectPreservesUncPaths(): void
    {
        $path = '\\\\server\\share\\theme-packages';

        self::assertSame(
            $path,
            OutputPath::detect($path)->resolve('C:\\theme-core'),
        );
    }
}
