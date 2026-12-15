<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Artifacts\Contracts;
interface AssetRegistrationInterface
{
    public function handle(): string;
    public function type(): string;
    public function source(): string;
    /** @return list<string> */
    public function dependencies(): array;
}
