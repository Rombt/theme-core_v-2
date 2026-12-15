<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\WordPress\Assets;
use ArrayIterator;
use Rombt\ThemeCore\Artifacts\Contracts\AssetRegistrationCollectionInterface;
use Rombt\ThemeCore\Artifacts\Contracts\AssetRegistrationInterface;
use Traversable;
final readonly class AssetRegistrationCollection implements AssetRegistrationCollectionInterface
{
    /** @param list<AssetRegistrationInterface> $registrations */
    public function __construct(private array $registrations) {}
    /** @return Traversable<AssetRegistrationInterface> */
    public function getIterator(): Traversable { return new ArrayIterator($this->registrations); }
}
