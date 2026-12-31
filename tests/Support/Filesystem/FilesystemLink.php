<?php

declare(strict_types=1);

namespace Tests\\Support\\Filesystem;

use Symfony\\Component\\Process\\Process;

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
            }

            if ($this->isValidLink($target, $link, $directory)) {
                return true;
            }

            $this->lastFailure = sprintf(
                'Native symbolic link was created but could not be verified. target="%s", link="%s".',
                $target,
                $link,
            );

            return false;
        }

        if (DIRECTORY_SEPARATOR !== '\\\\' || !class_exists(Process::class)) {
            $this->lastFailure = 'Native symbolic link creation failed; no platform fallback is available.';
            return false;
        }

        $linkPath = str_replace('/', '\\\\', $link);
        $targetPath = str_replace('/', '\\\\', $target);
        $switch = $directory ? ' /J' : '';
        $command = sprintf('cmd.exe /d /c mklink%s "%s" "%s"', $switch, $linkPath, $targetPath);

        try {
            $process = Process::fromShellCommandline($command);
            $process->run();

            clearstatcache(true, $link);
            $linkExists = $directory ? is_dir($link) : is_file($link);

            if ($linkExists) {
                // Register immediately. A later assertion or validation failure
                // must never leave a successfully-created link behind.
                $this->links[] = $link;
            }

            if ($process->isSuccessful() && $linkExists) {
                // mklink's successful exit status confirms that the exact
                // target/link pair passed to the command was created. Do not
                // require realpath() equality here: PHP/Windows versions differ
                // in how realpath() canonicalizes file symlinks and junctions.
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
        } catch (\\Throwable $exception) {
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

    private function isValidLink(string $target, string $link, bool $directory): bool
    {
        clearstatcache(true, $target);
        clearstatcache(true, $link);

        $linkExists = $directory ? is_dir($link) : is_file($link);
        $resolvedLink = realpath($link);
        $resolvedTarget = realpath($target);

        return $linkExists
            && $resolvedLink !== false
            && $resolvedTarget !== false
            && $this->pathsEqual($resolvedLink, $resolvedTarget);
    }

    private function pathsEqual(string $left, string $right): bool
    {
        $normalize = static function (string $path): string {
            $path = str_replace('/', DIRECTORY_SEPARATOR, $path);

            if (DIRECTORY_SEPARATOR === '\\\\') {
                if (str_starts_with($path, '\\\\?\\UNC\\')) {
                    $path = '\\\\' . substr($path, 8);
                } elseif (str_starts_with($path, '\\\\?\\')) {
                    $path = substr($path, 4);
                }

                return strtolower(rtrim($path, '\\\\'));
            }

            return rtrim($path, DIRECTORY_SEPARATOR);
        };

        return $normalize($left) === $normalize($right);
    }
}
