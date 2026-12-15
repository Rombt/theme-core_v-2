<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Integration\Contracts;
use Rombt\ThemeCore\Integration\IntegrationContext;
interface InitializableIntegrationInterface extends IntegrationInterface
{
    public function initialize(IntegrationContext $context): void;
}
