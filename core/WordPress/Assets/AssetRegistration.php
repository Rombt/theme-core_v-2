<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\WordPress\Assets;
use Rombt\ThemeCore\Artifacts\Contracts\AssetRegistrationInterface;
final readonly class AssetRegistration implements AssetRegistrationInterface
{
    /** @param list<string> $dependencies */
    public function __construct(private string $handle, private string $type, private string $source, private array $dependencies = []) {}
    public function handle(): string { return $this->handle; }
    public function type(): string { return $this->type; }
    public function source(): string { return $this->source; }
    /** @return list<string> */
    public function dependencies(): array { return $this->dependencies; }
}
