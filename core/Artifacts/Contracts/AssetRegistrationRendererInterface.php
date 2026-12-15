<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Artifacts\Contracts;
interface AssetRegistrationRendererInterface
{
    public function render(AssetRegistrationCollectionInterface $registrations): string;
}
