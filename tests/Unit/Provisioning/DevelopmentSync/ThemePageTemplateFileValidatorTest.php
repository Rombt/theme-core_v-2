<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning\DevelopmentSync;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Provisioning\DevelopmentSync\ThemePageTemplateFileValidator;
use RuntimeException;
use Tests\Support\Filesystem\FilesystemLink;

final class ThemePageTemplateFileValidatorTest extends TestCase
{
    private string $themeRoot;
    private FilesystemLink $filesystemLink;

    protected function setUp(): void
    {
        $this->filesystemLink = new FilesystemLink();
        $temporaryPath = tempnam(sys_get_temp_dir(), 'theme-template-');
        self::assertNotFalse($temporaryPath);
        unlink($temporaryPath);
        mkdir($temporaryPath);
        $this->themeRoot = $temporaryPath;
    }

    protected function tearDown(): void
    {
        $this->filesystemLink->removeAll();
        $this->removeDirectory($this->themeRoot);
    }

    public function testAcceptsAnExistingThemeRelativePhpFile(): void
    {
        $this->createFile('page-templates/full-width.php');

        (new ThemePageTemplateFileValidator())->assertExists(
            $this->themeRoot,
            'page-templates/full-width.php',
        );

        self::assertTrue(true);
    }

    public function testRejectsMissingFile(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not exist');

        (new ThemePageTemplateFileValidator())->assertExists($this->themeRoot, 'page-templates/missing.php');
    }

    public function testRejectsPathTraversal(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('invalid path segment');

        (new ThemePageTemplateFileValidator())->assertExists($this->themeRoot, '../outside.php');
    }

    public function testRejectsAbsolutePath(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('theme-relative');

        (new ThemePageTemplateFileValidator())->assertExists($this->themeRoot, $this->themeRoot . '/template.php');
    }

    public function testRejectsBackslashPathSeparators(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('theme-relative');

        (new ThemePageTemplateFileValidator())->assertExists($this->themeRoot, 'page-templates\\full-width.php');
    }

    public function testRejectsNonPhpFile(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must reference a PHP file');

        (new ThemePageTemplateFileValidator())->assertExists($this->themeRoot, 'page-templates/template.html');
    }

    public function testRejectsDirectoryEvenWhenItsNameHasPhpExtension(): void
    {
        mkdir($this->themeRoot . DIRECTORY_SEPARATOR . 'template.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not exist');

        (new ThemePageTemplateFileValidator())->assertExists($this->themeRoot, 'template.php');
    }

    public function testRejectsSymbolicLink(): void
    {
        $outsideFile = tempnam(sys_get_temp_dir(), 'outside-template-');
        self::assertNotFalse($outsideFile);

        $linkDirectory = $this->themeRoot . DIRECTORY_SEPARATOR . 'page-templates';
        mkdir($linkDirectory);
        $link = $linkDirectory . DIRECTORY_SEPARATOR . 'linked.php';

        if (!$this->filesystemLink->createFileSymlink($outsideFile, $link)) {
            unlink($outsideFile);
            self::markTestSkipped(
                'Unable to create a file symlink in this environment. '
                . ($this->filesystemLink->lastFailure() ?? ''),
            );
        }

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('symbolic link');

            (new ThemePageTemplateFileValidator())->assertExists($this->themeRoot, 'page-templates/linked.php');
        } finally {
            $this->filesystemLink->removeAll();
            unlink($outsideFile);
        }
    }

    private function createFile(string $relativePath): void
    {
        $path = $this->themeRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($path, '<?php');
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (new \FilesystemIterator($directory) as $item) {
            if ($item->isDir() && !$item->isLink()) {
                $this->removeDirectory($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }
}
