<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Integration;
use Rombt\ThemeCore\Platform\PlatformDescriptor;
use Rombt\ThemeCore\Platform\TargetPlatform;
final readonly class IntegrationContext
{
    public function __construct(private TargetPlatform $target, private PlatformDescriptor $platform) {}
    public function target(): TargetPlatform { return $this->target; }
    public function platform(): PlatformDescriptor { return $this->platform; }
}
