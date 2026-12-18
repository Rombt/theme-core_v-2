<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes;

use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemeComponentDomainInterface;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\Definitions\FunctionDefinition;

final readonly class NodesConfiguration implements ThemeComponentDomainInterface
{
    private NodeCollection $nodes;

    /**
     * @param array<string, array<string, mixed>> $nodes
     */
    public function __construct(array $nodes)
    {
        $collection = [];

        foreach ($nodes as $id => $node) {
            if (!is_array($node)) {
                throw new \InvalidArgumentException(
                    sprintf('Node "%s" definition must be an array.', $id),
                );
            }

            $collection[] = $this->createNode((string) $id, $node);
        }

        $this->nodes = new NodeCollection($collection);
    }

    /**
     * @param array<string, mixed> $node
     */
    private function createNode(string $id, array $node): Node
    {
        $rawInputs = $node['inputs'] ?? [];

        if (!is_array($rawInputs)) {
            throw new \InvalidArgumentException(
                sprintf('Node "%s" inputs must be an array.', $id),
            );
        }

        $inputs = [];

        foreach ($rawInputs as $inputId => $input) {
            if (!is_string($inputId) || !is_array($input)) {
                throw new \InvalidArgumentException(
                    sprintf('Node "%s" inputs must be keyed definitions.', $id),
                );
            }

            if (!is_string($input['type'] ?? null)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Input "%s" on Node "%s" requires a string type.',
                        $inputId,
                        $id,
                    ),
                );
            }

            $required = $input['required'] ?? false;
            $nullable = $input['nullable'] ?? false;

            if (!is_bool($required) || !is_bool($nullable)) {
                throw new \InvalidArgumentException(
                    sprintf('Input flags on Node "%s" must be bool.', $id),
                );
            }

            if (array_diff(array_keys($input), ['type', 'required', 'nullable', 'default']) !== []) {
                throw new \InvalidArgumentException(
                    sprintf('Input "%s" on Node "%s" contains unknown keys.', $inputId, $id),
                );
            }

            $inputs[] = new NodeInputDefinition(
                $inputId,
                $input['type'],
                $required,
                $nullable,
                $input['default'] ?? null,
                array_key_exists('default', $input),
            );
        }

        return new Node(
            id: $id,
            type: new NodeType(value: (string) ($node['type'] ?? '')),
            resource: isset($node['resource']) ? (string) $node['resource'] : null,
            name: (string) ($node['name'] ?? ''),
            strategy: isset($node['strategy']) ? (string) $node['strategy'] : null,
            description: isset($node['description']) ? (string) $node['description'] : null,
            capabilities: array_values($node['capabilities'] ?? []),
            metadata: is_array($node['metadata'] ?? null) ? $node['metadata'] : [],
            rendering: isset($node['rendering']) ? (string) $node['rendering'] : null,
            function: $this->createFunctionDefinition($node['function'] ?? null),
            inputs: new NodeInputCollection($inputs),
        );
    }

    private function createFunctionDefinition(mixed $function): ?FunctionDefinition
    {
        if (!is_array($function)) {
            return null;
        }

        return new FunctionDefinition(
            enabled: (bool) ($function['enabled'] ?? false),
            order: (int) ($function['order'] ?? 0),
        );
    }

    public function nodes(): NodeCollection
    {
        return $this->nodes;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function toArray(): array
    {
        $result = [];

        foreach ($this->nodes as $node) {
            $definition = [
                'type' => $node->type()->value(),
                'resource' => $node->resource(),
                'name' => $node->name(),
                'strategy' => $node->strategy(),
                'description' => $node->description(),
                'capabilities' => $node->capabilities(),
                'metadata' => $node->metadata(),
                'rendering' => $node->rendering(),
                'function' => $node->functionDefinition()?->toArray(),
            ];

            if (count($node->inputs()) > 0) {
                $inputs = [];

                foreach ($node->inputs() as $input) {
                    $inputDefinition = [
                        'type' => $input->type(),
                        'required' => $input->required(),
                        'nullable' => $input->nullable(),
                    ];

                    if ($input->hasDefault()) {
                        $inputDefinition['default'] = $input->default();
                    }

                    $inputs[$input->id()] = $inputDefinition;
                }

                $definition['inputs'] = $inputs;
            }

            $result[$node->id()] = $definition;
        }

        return $result;
    }
}