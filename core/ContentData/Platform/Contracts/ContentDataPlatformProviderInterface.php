<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\ContentData\Platform\Contracts;
use Rombt\ThemeCore\ContentData\Platform\ContentPlatformMappingValidationResult;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsConfiguration;
interface ContentDataPlatformProviderInterface
{
    public function validateMappings(ContentModelConfiguration $model, PlatformExtensionsConfiguration $extensions): ContentPlatformMappingValidationResult;
    public function resolveCompositionTemplate(Composition $composition): string;
}
