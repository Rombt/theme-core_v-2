<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeIR\Domains\Templates;

use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateIdentity;

final readonly class Template
{
    public function __construct(
        private TemplateIdentity $identity,
        private TemplateTree $tree,
        private ?string $pageTemplateName = null,
        private ?string $pageTemplateFile = null,
    ) {
    }

    public function identity(): TemplateIdentity
    {
        return $this->identity;
    }

    public function tree(): TemplateTree
    {
        return $this->tree;
    }

    public function pageTemplateName(): ?string
    {
        return $this->pageTemplateName;
    }

    public function pageTemplateFile(): ?string
    {
        return $this->pageTemplateFile;
    }
}
