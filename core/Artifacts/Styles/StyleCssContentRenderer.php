<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\Styles;

use InvalidArgumentException;
use Rombt\ThemeCore\Artifacts\Styles\Contracts\StyleCssContentRendererInterface;
use Rombt\ThemeCore\ThemeConfiguration\ThemeArchitecture;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;

final readonly class StyleCssContentRenderer implements
    StyleCssContentRendererInterface
{
    public function render(
        ThemeConfigurationPackage $package,
        ThemeArchitecture $architecture,
    ): string {
        $configuration = $package->configuration();

        $themeName = $configuration['name'] ?? null;

        if (!is_string($themeName) || trim($themeName) === '') {
            throw new InvalidArgumentException(
                'Theme package field [name] is required to generate style.css.',
            );
        }

        $themeName = trim($themeName) . ' ' . ucfirst($architecture->value);

        $headers = [
            'Theme Name' => $themeName,
            'Description' => $configuration['description'] ?? null,
            'Version' => $configuration['version'] ?? null,
            'Author' => $configuration['author'] ?? null,
            'Author URI' => $configuration['author_uri'] ?? null,
            'Theme URI' => $configuration['theme_uri'] ?? null,
            'Text Domain' => $configuration['text_domain'] ?? null,
        ];

        $lines = ['/*'];

        foreach ($headers as $header => $value) {
            if ($value === null) {
                continue;
            }

            if (!is_string($value) && !is_numeric($value)) {
                throw new InvalidArgumentException(
                    sprintf('Theme package metadata [%s] must be a scalar value.', $header),
                );
            }

            $value = trim((string) $value);

            if ($value === '') {
                continue;
            }

            if (str_contains($value, "\r") || str_contains($value, "\n")) {
                throw new InvalidArgumentException(
                    sprintf('Theme package metadata [%s] must not contain line breaks.', $header),
                );
            }

            $lines[] = $header . ': ' . $value;
        }

        $lines[] = '*/';

        return implode("\n", $lines) . "\n";
    }
}
