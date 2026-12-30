<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDiagnostic;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistry;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;

final readonly class ThemeConfigurationPackage implements ThemePackageInterface
{
    public function __construct(
        private ThemePackageInterface $package,
        private DomainCollection $domains,
        private ComponentLibraryRegistry $componentLibraries = new ComponentLibraryRegistry(),
    ) {
    }

    public function id(): PackageId { return $this->package->id(); }
    public function path(): string { return $this->package->path(); }
    public function configuration(): array { return $this->package->configuration(); }
    public function domains(): DomainCollection { return $this->domains; }
    public function componentLibraries(): ComponentLibraryCatalog { return $this->componentLibraries; }

    /** @return list<ComponentLibraryDiagnostic> */
    public function componentLibraryDiagnostics(): array { return $this->componentLibraries->diagnostics(); }

    public function package(): ThemePackageInterface { return $this->package; }
}
