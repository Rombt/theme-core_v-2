<?php

declare(strict_types=1);

namespace Rombt\\ThemeComponentLibrary\\Preview;

final class PreviewDataGuard
{
    /** @var list<string> */
    private array $missing = [];

    public function requireValue(mixed $value, string $label): mixed
    {
        if ($value === null || $value === '' || $value === []) {
            $this->missing[] = $label;
        }

        return $value;
    }

    public function missing(string $label): void
    {
        $this->missing[] = $label;
    }

    /** @return list<string> */
    public function missingItems(): array
    {
        return array_values(array_unique($this->missing));
    }
}
