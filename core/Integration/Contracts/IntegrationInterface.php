<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Integration\Contracts;
use Rombt\ThemeCore\Platform\TargetPlatform;
interface IntegrationInterface
{
    public function id(): string;
    public function supports(TargetPlatform $platform): bool;
}
