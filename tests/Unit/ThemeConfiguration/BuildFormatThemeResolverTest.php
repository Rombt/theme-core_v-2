<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Rombt\ThemeCore\ThemeConfiguration\BuildFormatThemeResolver;

final class BuildFormatThemeResolverTest extends TestCase
{
    public function testEnablesFormattingOnlyWhenPackageSettingIsTrue(): void
    {
        $resolver = new BuildFormatThemeResolver();
        self::assertTrue($resolver->resolve(['build' => ['format_theme' => true]]));
        self::assertFalse($resolver->resolve(['build' => ['format_theme' => false]]));
    }

    public function testDisablesFormattingWhenSettingIsMissing(): void
    {
        $resolver = new BuildFormatThemeResolver();
        self::assertFalse($resolver->resolve([]));
        self::assertFalse($resolver->resolve(['build' => []]));
    }

    public function testRejectsNonBooleanSetting(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Theme package field [build.format_theme] must be bool.');
        (new BuildFormatThemeResolver())->resolve(['build' => ['format_theme' => 'true']]);
    }
}
