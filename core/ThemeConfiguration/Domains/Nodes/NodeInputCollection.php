<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

final readonly class NodeInputCollection implements IteratorAggregate, Countable
{
    /** @var array<string, NodeInputDefinition> */
    private array $inputs;

    /** @param iterable<NodeInputDefinition> $inputs */
    public function __construct(iterable $inputs = [])
    {
        $indexed = [];

        foreach ($inputs as $input) {
            if (isset($indexed[$input->id()])) {
                throw new \InvalidArgumentException(
                    sprintf('Duplicate Node Input "%s".', $input->id()),
                );
            }

            $indexed[$input->id()] = $input;
        }

        $this->inputs = $indexed;
    }

    public function find(string $id): ?NodeInputDefinition
    {
        return $this->inputs[$id] ?? null;
    }

    /** @return array<string, NodeInputDefinition> */
    public function all(): array
    {
        return $this->inputs;
    }

    public function count(): int
    {
        return count($this->inputs);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->inputs);
    }
}