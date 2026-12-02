<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration;

use InvalidArgumentException;
use Rombt\ThemeCore\Configuration\ValueObject\OutputPath;

final class ResourcePackagePathResolver
{
    public function resolve(string $packagePath, mixed $resourcePackage): string
    {
        if (trim($packagePath) === '') {
            throw new InvalidArgumentException('Selected theme package path must not be empty.');
        }

        if (!is_string($resourcePackage) || trim($resourcePackage) === '') {
            throw new InvalidArgumentException(
                'Configuration field [theme.resource_package] must be a non-empty string.',
            );
        }

        return OutputPath::detect(trim($resourcePackage))->resolve($packagePath);
    }
}
