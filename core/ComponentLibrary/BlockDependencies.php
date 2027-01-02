<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class BlockDependencies
{
    /**
     * @param list<Identifier> $blocks
     * @param list<Identifier> $nodes
     * @param list<Identifier> $compositions
     * @param list<ResourceReference> $resources
     */
    private function __construct(
        public array $blocks,
        public array $nodes,
        public array $compositions,
        public array $resources,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $unknown = array_diff(array_keys($data), ['blocks', 'nodes', 'compositions', 'resources']);
        if ($unknown !== []) {
            throw new InvalidArgumentException(
                'Unknown Block dependency fields: ' . implode(', ', $unknown) . '.',
            );
        }

        return new self(
            self::identifiers($data, 'blocks'),
            self::identifiers($data, 'nodes'),
            self::identifiers($data, 'compositions'),
            self::resourceReferences($data),
        );
    }

    /** @param array<string, mixed> $data
     *  @return list<ResourceReference>
     */
    private static function resourceReferences(array $data): array
    {
        $values = array_key_exists('resources', $data) ? $data['resources'] : [];
        if (!is_array($values) || !array_is_list($values)) {
            throw new InvalidArgumentException('Block dependency "resources" must be a list.');
        }

        $result = [];
        $seen = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException('Block dependency "resources" entries must be strings.');
            }

            $reference = ResourceReference::fromString($value);
            if (isset($seen[$reference->value])) {
                throw new InvalidArgumentException(sprintf(
                    'Duplicate "resources" dependency "%s".',
                    $reference->value,
                ));
            }

            $seen[$reference->value] = true;
            $result[] = $reference;
        }

        return $result;
    }

    /** @param array<string, mixed> $data
     *  @return list<Identifier>
     */
    private static function identifiers(array $data, string $key): array
    {
        $values = array_key_exists($key, $data) ? $data[$key] : [];
        if (!is_array($values) || !array_is_list($values)) {
            throw new InvalidArgumentException(
                sprintf('Block dependency "%s" must be a list.', $key),
            );
        }

        $result = [];
        $seen = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException(
                    sprintf('Block dependency "%s" entries must be strings.', $key),
                );
            }

            $identifier = Identifier::fromString($value);
            if (isset($seen[$identifier->value])) {
                throw new InvalidArgumentException(
                    sprintf('Duplicate "%s" dependency "%s".', $key, $identifier->value),
                );
            }

            $seen[$identifier->value] = true;
            $result[] = $identifier;
        }

        return $result;
    }
}
