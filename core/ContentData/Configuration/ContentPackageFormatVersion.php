<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Configuration;

use InvalidArgumentException;

final class ContentPackageFormatVersion
{
    public const CURRENT = 1;

    /** @param array<string, mixed> $configuration */
    public static function assertSupported(array $configuration): void
    {
        $version = $configuration['format_version'] ?? null;
        if (!is_int($version) || $version !== self::CURRENT) {
            throw new InvalidArgumentException(sprintf(
                'Content Configuration Package format_version must be the supported integer %d.',
                self::CURRENT,
            ));
        }
    }
}
