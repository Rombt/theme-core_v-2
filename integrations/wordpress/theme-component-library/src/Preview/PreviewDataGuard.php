<?php

declare(strict_types=1);

namespace Rombt\\ThemeComponentLibrary\\Preview;

final class PreviewDataGuard
{
    private static ?self $active = null;

    /** @var list<string> */
    private array $missing = [];

    public static function activate(self $guard): void
    {
        self::$active = $guard;
    }

    public static function deactivate(): void
    {
        self::$active = null;
    }

    public static function current(): ?self
    {
        return self::$active;
    }

    public function requireValue(mixed $value, string $label): mixed
    {
        if ($value === null || $value === '' || $value === []) {
            $this->missing($label);
        }

        return $value;
    }

    public function missing(string $label): void
    {
        $label = trim($label);
        if ($label !== '') {
            $this->missing[] = $label;
        }
    }

    /** @return list<string> */
    public function missingItems(): array
    {
        return array_values(array_unique($this->missing));
    }

    public function notice(): string
    {
        $items = $this->missingItems();
        if ($items === []) {
            return '';
        }

        $labels = array_map('esc_html', $items);

        return '<div class="tcl-preview-data-warning" role="status">'
            . '<strong>' . esc_html__('Preview unavailable: required Site Data is missing.', 'theme-component-library') . '</strong>'
            . '<ul><li>' . implode('</li><li>', $labels) . '</li></ul></div>';
    }
}
