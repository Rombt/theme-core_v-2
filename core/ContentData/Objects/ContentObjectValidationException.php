<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Objects;

use RuntimeException;

final class ContentObjectValidationException extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(private readonly array $errors)
    {
        parent::__construct("Content Object validation failed:\n- " . implode("\n- ", $errors));
    }

    /** @return list<string> */
    public function errors(): array { return $this->errors; }
}
