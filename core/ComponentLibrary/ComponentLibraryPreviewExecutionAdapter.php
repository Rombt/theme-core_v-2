<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\ComponentLibrary;

interface ComponentLibraryPreviewExecutionAdapter
{
    public function render(ComponentLibraryPreviewContext $context): string;
}
