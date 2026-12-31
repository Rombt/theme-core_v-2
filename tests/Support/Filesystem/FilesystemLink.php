<?php

declare(strict_types=1);

namespace Tests\Support\Filesystem;

use Symfony\Component\Process\Process;

/**
 * Creates and safely removes filesystem links used by path-containment tests.
 *
 * Windows directory junctions are used as a fallback for directory symlinks.
 * File links remain symbolic links and are never replaced with junctions.
 */
final class FilesystemLink
{
    /** @var list<string> */
    private array $links = [];

    private ?string $lastFailure = null;

    public function createFileSymlink(string $target, string $link): bool
    {
        return $this->createLink($target, $link, false);
    }

    public function createDirectorySymlink(string $target, string $link): bool
    {
        return $this->createLink($target, $link, true);
    }

    public function lastFailure(): ?string
    {
        return $this->lastFailure;
    }

    public function removeAll(): void
    {
        foreach (array_reverse($this->links) as $link) {
            clearstatcache(true, $link);

            // is_dir() follows directory symlinks and junctions. rmdir()
            // removes the link itself on Windows without traversing its target.
            if (is_dir($link)) {
                @rmdir($link);
            } else {
                @unlink($link);
            }

            clearstatcache(true, $link);
        }

        $this->links = [];
    }

    private function createLink(string $target, string $link, bool $directory): bool
    {
        $this->lastFailure = null;
        clearstatcache(true, $target);
        clearstatcache(true, $link);

        $targetExists = $directory ? is_dir($target) : is_file($target);
        if (!$targetExists) {
            $this->lastFailure = sprintf('Link target does not exist or has the wrong type: "%s".', $target);
            return false;
        }

        if ($this->pathExists($link)) {
            $this->lastFailure = sprintf('Link path already exists: "%s".', $link);
            return false;
        }

        if (@symlink($target, $link)) {
            if ($this->pathExists($link)) {
                $this->links[] = $link;
                return true;
            }

            $this->lastFailure = sprintf(
                'Native symbolic link creation reported success but the link was not found: "%s".',
                $link,
            );

            return false;
        }

        if ($this->pathExists($link)) {
            // The OS may have created the link even when PHP reported failure.
            // Track it before returning so tearDown can always clean it up.
            $this->links[] = $link;
            $this->lastFailure = sprintf(
                'Native symbolic link creation failed although a filesystem entry appeared at "%s".',
                $link,
            );

            return false;
        }

        if (DIRECTORY_SEPARATOR !== '\\' || !class_exists(Process::class)) {
            $this->lastFailure = 'Native symbolic link creation failed; no platform fallback is available.';
            return false;
        }

        $linkPath = str_replace('/', '\\', $link);
        $targetPath = str_replace('/', '\\', $target);
        $switch = $directory ? ' /J' : '';
        $command = sprintf('cmd.exe /d /c mklink%s "%s" "%s"', $switch, $linkPath, $targetPath);

        try {
            $process = Process::fromShellCommandline($command);
            $process->run();

            clearstatcache(true, $link);
            $linkExists = $directory ? is_dir($link) : is_file($link);

            if ($linkExists) {
                // Register immediately, including when later validation fails.
                $this->links[] = $link;
            }

            if ($process->isSuccessful() && $linkExists) {
                // The successful mklink exit code confirms creation of the
                // exact target/link pair supplied above. Avoid realpath()
                // equality checks here: PHP/Windows versions differ in how
                // realpath() canonicalizes file symlinks and directory junctions.
                return true;
            }

            if (!$process->isSuccessful()) {
                $this->lastFailure = sprintf(
                    'Windows mklink failed (exit code: %s). stdout: %s stderr: %s',
                    (string) $process->getExitCode(),
                    trim($process->getOutput()) ?: '(empty)',
                    trim($process->getErrorOutput()) ?: '(empty)',
                );
            } else {
                $this->lastFailure = sprintf(
                    'Windows mklink reported success but the expected %s link was not found: "%s". stdout: %s',
                    $directory ? 'directory' : 'file',
                    $link,
                    trim($process->getOutput()) ?: '(empty)',
                );
            }
        } catch (\Throwable $exception) {
            $this->lastFailure = sprintf(
                'Unable to execute Windows mklink: %s: %s',
                $exception::class,
                $exception->getMessage(),
            );
        }

        return false;
    }

    private function pathExists(string $path): bool
    {
        clearstatcache(true, $path);

        return is_link($path) || is_file($path) || is_dir($path);
    }
}
