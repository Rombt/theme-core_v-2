<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\Contracts;

use IteratorAggregate;
use Traversable;

/**
 * @extends IteratorAggregate<int, AssetRegistrationInterface>
 */
interface AssetRegistrationCollectionInterface extends IteratorAggregate
{
    /** @return Traversable<int, AssetRegistrationInterface> */
    public function getIterator(): Traversable;
}
