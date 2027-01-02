<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollectionBuilder;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesConfiguration;
use Throwable;

final readonly class PortableBlockDescriptor
{
    public const string CONTRACT_VERSION = '1.0';

    /**
     * @param array<string, string> $resourceMap Map of Theme Resource ID to a
     *        block-relative source path.
     * @param array<string, array<string, mixed>> $nodeDefinitions
     * @param array<string, array<string, mixed>> $compositionDefinitions
     */
    private function __construct(
        public Identifier $id,
        public string $rootType,
        public Identifier $rootId,
        public array $resourceMap,
        public NodesConfiguration $nodes,
        public CompositionsConfiguration $compositions,
        public BlockDependencies $dependencies,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        self::assertKeys(
            $data,
            ['contract_version', 'id', 'root', 'resource_map', 'nodes', 'compositions', 'dependencies'],
        );

        $version = $data['contract_version'] ?? null;
        if ($version !== self::CONTRACT_VERSION) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported portable Block contract version "%s".',
                is_scalar($version) ? (string) $version : gettype($version),
            ));
        }

        $id = Identifier::fromString(self::requiredString($data, 'id'));
        $root = $data['root'] ?? null;
        if (!is_array($root)) {
            throw new InvalidArgumentException('Portable Block "root" must be an array.');
        }
        self::assertKeys($root, ['type', 'id'], 'root');

        $rootType = self::requiredString($root, 'type');
        if (!in_array($rootType, ['node', 'composition'], true)) {
            throw new InvalidArgumentException('Portable Block root type must be "node" or "composition".');
        }
        $rootId = Identifier::fromString(self::requiredString($root, 'id'));

        $resourceMap = self::resourceMap(array_key_exists('resource_map', $data) ? $data['resource_map'] : []);
        $nodeDefinitions = self::definitions(array_key_exists('nodes', $data) ? $data['nodes'] : [], 'nodes');
        $compositionDefinitions = self::definitions(array_key_exists('compositions', $data) ? $data['compositions'] : [], 'compositions');
        $dependenciesData = array_key_exists('dependencies', $data) ? $data['dependencies'] : [];
        if (!is_array($dependenciesData)) {
            throw new InvalidArgumentException('Portable Block "dependencies" must be an array.');
        }
        $dependencies = BlockDependencies::fromArray($dependenciesData);

        if ($rootType === 'node' && !array_key_exists($rootId->value, $nodeDefinitions)) {
            throw new InvalidArgumentException(sprintf(
                'Portable Block root Node "%s" is not defined inside the Block.',
                $rootId->value,
            ));
        }
        if ($rootType === 'composition' && !array_key_exists($rootId->value, $compositionDefinitions)) {
            throw new InvalidArgumentException(sprintf(
                'Portable Block root Composition "%s" is not defined inside the Block.',
                $rootId->value,
            ));
        }

        self::validateDependencies($id, $resourceMap, $nodeDefinitions, $compositionDefinitions, $dependencies);
        self::validateResourceReferences($resourceMap, $nodeDefinitions, $compositionDefinitions, $dependencies);
        self::validateCompositionReferences($nodeDefinitions, $compositionDefinitions, $dependencies);

        $nodes = new NodesConfiguration($nodeDefinitions);
        $compositions = new CompositionsConfiguration($compositionDefinitions);

        // Reuse the existing Composition builder to validate definitions and
        // child-node shape instead of introducing a parallel structure model.
        try {
            (new CompositionCollectionBuilder())->build($compositions);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException(
                'Invalid portable Block Composition definitions: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        self::validateCompositionCycles($compositionDefinitions);

        return new self(
            $id,
            $rootType,
            $rootId,
            $resourceMap,
            $nodes,
            $compositions,
            $dependencies,
        );
    }

    /** @param array<string, mixed> $data @param list<string> $allowed */
    private static function assertKeys(array $data, array $allowed, string $context = 'portable Block'): void
    {
        $unknown = array_diff(array_keys($data), $allowed);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(
                'Unknown %s fields: %s.',
                $context,
                implode(', ', $unknown),
            ));
        }
    }

    /** @param array<string, mixed> $data */
    private static function requiredString(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Portable Block "%s" must be a non-empty string.', $key));
        }

        return $value;
    }

    /**
     * @return array<string, string>
     */
    private static function resourceMap(mixed $value): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidArgumentException(
                'Portable Block "resource_map" must map Theme Resource IDs to block-relative source paths.',
            );
        }

        $resourceMap = [];
        foreach ($value as $resourceId => $sourcePath) {
            if (!is_string($resourceId) || !is_string($sourcePath)) {
                throw new InvalidArgumentException('Portable Block resource mappings must contain string keys and values.');
            }

            $target = ResourceReference::fromString($resourceId);
            $source = ResourceReference::fromString($sourcePath);
            $resourceMap[$target->value] = $source->value;
        }

        return $resourceMap;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function definitions(mixed $value, string $key): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidArgumentException(sprintf('Portable Block "%s" must be an ID-keyed map.', $key));
        }

        $definitions = [];
        foreach ($value as $id => $definition) {
            if (!is_string($id)) {
                throw new InvalidArgumentException(sprintf('Portable Block "%s" IDs must be strings.', $key));
            }
            Identifier::fromString($id);
            if (!is_array($definition)) {
                throw new InvalidArgumentException(sprintf(
                    'Portable Block "%s" definition "%s" must be an array.',
                    $key,
                    $id,
                ));
            }
            $definitions[$id] = $definition;
        }

        return $definitions;
    }

    /**
     * @param array<string, array<string, mixed>> $nodes
     * @param array<string, array<string, mixed>> $compositions
     */
    private static function validateDependencies(
        Identifier $id,
        array $resourceMap,
        array $nodes,
        array $compositions,
        BlockDependencies $dependencies,
    ): void {
        foreach ($dependencies->blocks as $dependency) {
            if ($dependency->value === $id->value) {
                throw new InvalidArgumentException('A portable Block cannot depend on itself.');
            }
        }

        foreach ([
            'resource_map' => [$resourceMap, $dependencies->resources],
            'nodes' => [$nodes, $dependencies->nodes],
            'compositions' => [$compositions, $dependencies->compositions],
        ] as $kind => [$internal, $external]) {
            $externalIds = array_map(static fn (Identifier|ResourceReference $item): string => $item->value, $external);
            foreach ($internal as $internalId => $_) {
                if (in_array($internalId, $externalIds, true)) {
                    throw new InvalidArgumentException(sprintf(
                        'Portable Block %s "%s" cannot be both internal and an external dependency.',
                        rtrim($kind, 's'),
                        $internalId,
                    ));
                }
            }
        }
    }

    /**
     * @param array<string, string> $resourceMap
     * @param array<string, array<string, mixed>> $nodes
     * @param array<string, array<string, mixed>> $compositions
     */
    private static function validateResourceReferences(
        array $resourceMap,
        array $nodes,
        array $compositions,
        BlockDependencies $dependencies,
    ): void {
        $externalResources = array_map(
            static fn (ResourceReference $item): string => $item->value,
            $dependencies->resources,
        );
        foreach (['Node' => $nodes, 'Composition' => $compositions] as $kind => $definitions) {
            foreach ($definitions as $id => $definition) {
                if (!array_key_exists('resource', $definition) || $definition['resource'] === null) {
                    continue;
                }
                $resource = $definition['resource'];
                if (!is_string($resource)
                    || (!array_key_exists($resource, $resourceMap) && !in_array($resource, $externalResources, true))
                ) {
                    throw new InvalidArgumentException(sprintf(
                        '%s "%s" references undeclared portable resource "%s".',
                        $kind,
                        $id,
                        is_scalar($resource) ? (string) $resource : gettype($resource),
                    ));
                }
            }
        }
    }

    /**
     * @param array<string, array<string, mixed>> $nodes
     * @param array<string, array<string, mixed>> $compositions
     */
    private static function validateCompositionReferences(
        array $nodes,
        array $compositions,
        BlockDependencies $dependencies,
    ): void {
        $externalNodes = array_map(static fn (Identifier $item): string => $item->value, $dependencies->nodes);
        $externalCompositions = array_map(
            static fn (Identifier $item): string => $item->value,
            $dependencies->compositions,
        );

        $walk = function (array $children) use (&$walk, $nodes, $compositions, $externalNodes, $externalCompositions): void {
            foreach ($children as $child) {
                if (!is_array($child)) {
                    continue; // Existing CompositionCollectionBuilder reports malformed entries.
                }

                $nodeId = $child['node'] ?? null;
                $compositionId = $child['composition'] ?? null;

                if (is_string($nodeId)
                    && !array_key_exists($nodeId, $nodes)
                    && !in_array($nodeId, $externalNodes, true)
                ) {
                    throw new InvalidArgumentException(sprintf(
                        'Composition references undeclared Node dependency "%s".',
                        $nodeId,
                    ));
                }

                if (is_string($compositionId)
                    && !array_key_exists($compositionId, $compositions)
                    && !in_array($compositionId, $externalCompositions, true)
                ) {
                    throw new InvalidArgumentException(sprintf(
                        'Composition references undeclared Composition dependency "%s".',
                        $compositionId,
                    ));
                }

                if (isset($child['children']) && is_array($child['children'])) {
                    $walk($child['children']);
                }
            }
        };

        foreach ($compositions as $definition) {
            $children = $definition['children'] ?? [];
            if (is_array($children)) {
                $walk($children);
            }
        }
    }

    /**
     * @param array<string, array<string, mixed>> $compositions
     */
    private static function validateCompositionCycles(array $compositions): void
    {
        $graph = [];
        foreach ($compositions as $id => $definition) {
            $graph[$id] = [];
            $collect = static function (array $children) use (&$collect, &$graph, $id, $compositions): void {
                foreach ($children as $child) {
                    if (!is_array($child)) {
                        continue;
                    }
                    $target = $child['composition'] ?? null;
                    if (is_string($target) && array_key_exists($target, $compositions)) {
                        $graph[$id][] = $target;
                    }
                    if (isset($child['children']) && is_array($child['children'])) {
                        $collect($child['children']);
                    }
                }
            };
            $children = $definition['children'] ?? [];
            if (is_array($children)) {
                $collect($children);
            }
        }

        $visiting = [];
        $visited = [];
        $visit = function (string $id, array $stack = []) use (&$visit, &$visiting, &$visited, $graph): void {
            if (isset($visiting[$id])) {
                throw new InvalidArgumentException(sprintf(
                    'Circular portable Block Composition reference detected: %s.',
                    implode(' -> ', [...$stack, $id]),
                ));
            }
            if (isset($visited[$id])) {
                return;
            }

            $visiting[$id] = true;
            foreach ($graph[$id] ?? [] as $target) {
                $visit($target, [...$stack, $id]);
            }
            unset($visiting[$id]);
            $visited[$id] = true;
        };

        foreach (array_keys($graph) as $id) {
            $visit($id);
        }
    }
}
