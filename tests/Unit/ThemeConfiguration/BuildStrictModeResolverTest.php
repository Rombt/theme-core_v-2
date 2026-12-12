<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeConfiguration\BuildStrictModeResolver;

final class BuildStrictModeResolverTest extends TestCase
{
    private string $packagePath;

    protected function setUp(): void
    {
        $this->packagePath = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'theme-core-build-mode-'
            . bin2hex(random_bytes(5));

        mkdir($this->packagePath, 0777, true);
    }

    protected function tearDown(): void
    {
        $packageFile = $this->packagePath . DIRECTORY_SEPARATOR . 'package.php';
        if (is_file($packageFile)) {
            unlink($packageFile);
        }

        if (is_dir($this->packagePath)) {
            rmdir($this->packagePath);
        }
    }

    public function testDefaultsToStrictWhenPackageDoesNotDeclareBuildMode(): void
    {
        file_put_contents(
            $this->packagePath . DIRECTORY_SEPARATOR . 'package.php',
            '<?php return [];',
        );

        self::assertTrue((new BuildStrictModeResolver())->resolve($this->packagePath));
    }

    public function testReadsSoftModeFromPackageConfiguration(): void
    {
        file_put_contents(
            $this->packagePath . DIRECTORY_SEPARATOR . 'package.php',
            '<?php return [\'build\' => [\'strict\' => false]];',
        );

        self::assertFalse((new BuildStrictModeResolver())->resolve($this->packagePath));
    }

    public function testDefaultsToStrictWhenPackageEntryFileIsUnavailable(): void
    {
        self::assertTrue((new BuildStrictModeResolver())->resolve($this->packagePath));
    }
}
