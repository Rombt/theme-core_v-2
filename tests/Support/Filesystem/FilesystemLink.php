<?php

declare(strict_types=1);

namespace Tests\Support\Filesystem;

use Symfony\Component\Process\Process;

/**
 * Creates and safely removes filesystem links used by path-containment tests.
 *
 * Windows directory junctions are used as a fallback for directory symlinks.
 * File symlinks retain their original semantics and are skipped when the
 * operating system does not permit their creation.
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

            if (is_dir($link)) {
                // rmdir removes a directory symlink or junction without
                // traversing its target.
                @rmdir($link);
            } else {
                @unlink($link);
            }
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

        if (@symlink($target, $link) && $this->isValidLink($target, $link, $directory)) {
            $this->links[] = $link;
            return true;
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

            if ($process->isSuccessful()) {
                // Windows directory junctions are not reported consistently by
                // realpath() across PHP/Windows versions. A successful mklink /J
                // plus an existing directory is sufficient here; the consuming
                // path-resolver tests verify that the link cannot escape its root.
                $valid = $directory
                    ? is_dir($link) && realpath($target) !== false
                    : $this->isValidLink($target, $link, false);

                if ($valid) {
                    $this->links[] = $link;
                    return true;
                }

                // mklink may have created the link even if post-validation
                // fails. Track it so cleanup can remove it safely.
                if ($directory && is_dir($link)) {
                    $this->links[] = $link;
                }
            }

            $this->lastFailure = sprintf(
                'Windows mklink failed (exit code: %s). stdout: %s stderr: %s',
                (string) $process->getExitCode(),
                trim($process->getOutput()) ?: '(empty)',
                trim($process->getErrorOutput()) ?: '(empty)',
            );
        } catch (\Throwable $exception) {
            $this->lastFailure = sprintf(
                'Unable to execute Windows mklink: %s: %s',
                $exception::class,
                $exception->getMessage(),
            );
        }

        return false;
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

            if (DIRECTORY_SEPARATOR === '\\') {
                if (str_starts_with($path, '\\\\?\\UNC\\')) {
                    $path = '\\\\' . substr($path, 8);
                } elseif (str_starts_with($path, '\\\\?\\')) {
                    $path = substr($path, 4);
                }

                return strtolower(rtrim($path, '\\'));
            }

            return rtrim($path, DIRECTORY_SEPARATOR);
        };

        return $normalize($left) === $normalize($right);
    }
}
