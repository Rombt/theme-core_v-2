<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Objects;

use InvalidArgumentException;

final readonly class ContentObjectCollection implements \Countable
{
    /** @var array<string, ContentObject> */
    private array $objects;

    /** @param iterable<ContentObject> $objects */
    public function __construct(iterable $objects = [])
    {
        $indexed = [];

        foreach ($objects as $object) {
            $id = $object->objectId();
            if (isset($indexed[$id])) {
                throw new InvalidArgumentException(sprintf('Duplicate Content Object ID "%s".', $id));
            }
            $indexed[$id] = $object;
        }

        $this->objects = $indexed;
    }

    public function has(string $objectId): bool
    {
        return isset($this->objects[$objectId]);
    }

    public function get(string $objectId): ContentObject
    {
        return $this->objects[$objectId]
            ?? throw new \RuntimeException(sprintf('Content Object "%s" was not found.', $objectId));
    }

    /** @return array<string, ContentObject> */
    public function all(): array { return $this->objects; }

    public function count(): int { return count($this->objects); }
}
