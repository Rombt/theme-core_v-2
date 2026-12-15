<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Platform\Contracts;

use Rombt\ThemeCore\Artifacts\Contracts\ArtifactGeneratorInterface;
use Rombt\ThemeCore\Platform\PlatformBuildContext;
use Rombt\ThemeCore\Platform\RenderingArchitecture;

interface PlatformArtifactGeneratorFactoryInterface
{
    /** @return list<ArtifactGeneratorInterface> */
    public function create(RenderingArchitecture $architecture, PlatformBuildContext $context): array;
}
