<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution\\Infrastructure;

use JsonException;
use Rombt\\ThemeCore\\Provisioning\\Execution\\Contracts\\ProvisioningIdentityMapInterface;
use RuntimeException;

final readonly class FileProvisioningIdentityMap implements ProvisioningIdentityMapInterface
{
    public function __construct(private string $filePath)
    {
        if (trim($filePath) === '') {
            throw new \\InvalidArgumentException('Provisioning identity map path must not be empty.');
        }
    }

    public function find(string $platformId, string $provisioningPackageId, string $provisioningPageId): ?string
    {
        return $this->withLock(LOCK_SH, function () use ($platformId, $provisioningPackageId, $provisioningPageId): ?string {
            $data = $this->read();
            $value = $data[$platformId][$provisioningPackageId][$provisioningPageId] ?? null;

            return is_string($value) && $value !== '' ? $value : null;
        });
    }

    public function store(string $platformId, string $provisioningPackageId, string $provisioningPageId, string $nativeId): void
    {
        if ($nativeId === '') {
            throw new \\InvalidArgumentException('Native CMS identifier must not be empty.');
        }

        $this->withLock(LOCK_EX, function () use ($platformId, $provisioningPackageId, $provisioningPageId, $nativeId): void {
            $data = $this->read();
            $data[$platformId][$provisioningPackageId][$provisioningPageId] = $nativeId;

            $directory = dirname($this->filePath);
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf('Unable to create Provisioning state directory "%s".', $directory));
            }

            try {
                $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            } catch (JsonException $exception) {
                throw new RuntimeException('Unable to encode Provisioning identity map.', previous: $exception);
            }

            $temporary = $this->filePath . '.' . bin2hex(random_bytes(8)) . '.tmp';
            if (file_put_contents($temporary, $json, LOCK_EX) === false) {
                throw new RuntimeException('Unable to write temporary Provisioning identity map.');
            }
            if (!rename($temporary, $this->filePath)) {
                @unlink($temporary);
                throw new RuntimeException('Unable to atomically replace Provisioning identity map.');
            }
        });
    }

    /** @return array<string, array<string, array<string, string>>> */
    private function read(): array
    {
        if (!is_file($this->filePath)) {
            return [];
        }

        $contents = file_get_contents($this->filePath);
        if ($contents === false) {
            throw new RuntimeException('Unable to read Provisioning identity map.');
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Provisioning identity map contains invalid JSON.', previous: $exception);
        }

        if (!is_array($data)) {
            throw new RuntimeException('Provisioning identity map must contain a JSON object.');
        }

        return $data;
    }

    private function withLock(int $operation, callable $callback): mixed
    {
        $directory = dirname($this->filePath);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create Provisioning state directory "%s".', $directory));
        }

        $lock = fopen($this->filePath . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open Provisioning identity map lock file.');
        }

        try {
            if (!flock($lock, $operation)) {
                throw new RuntimeException('Unable to lock Provisioning identity map.');
            }

            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
