<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ContentData\Mapping;

use LogicException;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionMappingsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTreeBuilder;

final readonly class ContentCompositionMappingResolver
{
    public function __construct(
        private TemplateTreeBuilder $treeBuilder,
        private NodeCollection $nodes,
        private CompositionCollection $compositions,
    ) {
    }

    public function resolve(
        string $objectId,
        ContentConfigurationPackage $contentPackage,
        PageCompositionAssignmentsConfiguration $assignments,
        ContentCompositionMappingsConfiguration $mappings,
    ): ContentCompositionMappingResult {
        $errors = [];
        $resolved = [];
        $packageId = $contentPackage->id()->value();

        if ($assignments->contentPackage() !== $packageId) {
            return new ContentCompositionMappingResult(
                $objectId,
                '',
                '',
                [],
                [$this->error(
                    'Assignment references a different Content Configuration Package.',
                    $objectId,
                    null,
                    null,
                )],
            );
        }

        if (!$contentPackage->contentObjects()->has($objectId)) {
            return new ContentCompositionMappingResult(
                $objectId,
                '',
                '',
                [],
                [$this->error(
                    sprintf('Content Object "%s" was not found.', $objectId),
                    $objectId,
                    null,
                    null,
                )],
            );
        }

        $object = $contentPackage->contentObjects()->get($objectId);
        $compositionId = $assignments->assignments()[$objectId] ?? null;

        if (
            $compositionId === null
            || $this->compositions->find($compositionId) === null
        ) {
            return new ContentCompositionMappingResult(
                $objectId,
                $object->contentType(),
                (string) $compositionId,
                [],
                [$this->error(
                    sprintf(
                        'Composition assignment for "%s" is missing or unknown.',
                        $objectId,
                    ),
                    $objectId,
                    $object->contentType(),
                    (string) $compositionId,
                )],
            );
        }

        $rules = $mappings->find(
            $packageId,
            $object->contentType(),
            $compositionId,
        );

        if ($rules === null) {
            return new ContentCompositionMappingResult(
                $objectId,
                $object->contentType(),
                $compositionId,
                [],
                [$this->error(
                    'No Content-to-Composition Mapping exists for this Content Package, Content Type and Composition.',
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                )],
            );
        }

        $model = $contentPackage->domains()
            ->get(new DomainId('content-model'))
            ->configuration();

        $fieldDefinitions = $model->contentTypes()[$object->contentType()]['fields'] ?? [];

        try {
            $root = $this->treeBuilder
                ->build($this->compositions->find($compositionId))
                ->roots()[0];
        } catch (LogicException $exception) {
            return new ContentCompositionMappingResult(
                $objectId,
                $object->contentType(),
                $compositionId,
                [],
                [$this->error(
                    sprintf(
                        'Unable to resolve Composition Tree: %s',
                        $exception->getMessage(),
                    ),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                )],
            );
        }

        $mappedTargets = [];

        foreach ($rules as $rule) {
            $source = $rule['source'];
            $target = $rule['target'];
            $fieldDefinition = $fieldDefinitions[$source] ?? null;

            if (!is_array($fieldDefinition)) {
                $errors[] = $this->error(
                    sprintf('Unknown source field "%s".', $source),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                    ['source_field' => $source],
                );

                continue;
            }

            $targetNode = $this->findTarget($root, $target['path']);
            $path = implode('/', $target['path']);

            if ($targetNode === null || $targetNode->nodeId() === null) {
                $errors[] = $this->error(
                    sprintf('Target path "%s" does not resolve to a Node instance.', $path),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                    [
                        'target_path' => $path,
                        'source_field' => $source,
                    ],
                );

                continue;
            }

            $node = $this->nodes->find($targetNode->nodeId());

            if ($node === null) {
                $errors[] = $this->error(
                    sprintf('Node "%s" does not exist.', $targetNode->nodeId()),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                    [
                        'target_path' => $path,
                        'node_id' => $targetNode->nodeId(),
                        'source_field' => $source,
                    ],
                );

                continue;
            }

            $input = $node->inputs()->find($target['input']);

            if ($input === null) {
                $errors[] = $this->error(
                    sprintf('Node "%s" has no Input "%s".', $node->id(), $target['input']),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                    [
                        'target_path' => $path,
                        'node_id' => $node->id(),
                        'input_id' => $target['input'],
                        'source_field' => $source,
                    ],
                );

                continue;
            }

            $targetKey = $path . ':' . $input->id();

            if (isset($mappedTargets[$targetKey])) {
                $errors[] = $this->error(
                    sprintf('Node Input "%s" is mapped more than once.', $targetKey),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                    [
                        'target_path' => $path,
                        'node_id' => $node->id(),
                        'input_id' => $input->id(),
                        'source_field' => $source,
                    ],
                );

                continue;
            }

            $mappedTargets[$targetKey] = true;

            if (($fieldDefinition['type'] ?? null) !== $input->type()) {
                $errors[] = $this->error(
                    sprintf(
                        'Incompatible types for "%s" -> "%s": %s and %s.',
                        $source,
                        $targetKey,
                        (string) ($fieldDefinition['type'] ?? 'unknown'),
                        $input->type(),
                    ),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                    [
                        'target_path' => $path,
                        'node_id' => $node->id(),
                        'input_id' => $input->id(),
                        'source_field' => $source,
                    ],
                );

                continue;
            }

            $hasValue = array_key_exists($source, $object->fields());
            $value = $hasValue ? $object->fields()[$source] : null;
            $sourceField = $hasValue ? $source : null;

            if (!$hasValue && array_key_exists('default', $rule)) {
                $value = $rule['default'];
                $hasValue = true;
            } elseif (!$hasValue && $input->hasDefault()) {
                $value = $input->default();
                $hasValue = true;
            }

            if (!$hasValue) {
                if ($input->required()) {
                    $errors[] = $this->error(
                        sprintf('Required Input "%s" is unresolved.', $targetKey),
                        $objectId,
                        $object->contentType(),
                        $compositionId,
                        [
                            'target_path' => $path,
                            'node_id' => $node->id(),
                            'input_id' => $input->id(),
                            'source_field' => $source,
                        ],
                    );
                }

                continue;
            }

            if ($value === null && !$input->nullable()) {
                $errors[] = $this->error(
                    sprintf('Input "%s" does not allow null.', $targetKey),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                    [
                        'target_path' => $path,
                        'node_id' => $node->id(),
                        'input_id' => $input->id(),
                        'source_field' => $source,
                    ],
                );

                continue;
            }

            if (
                $value !== null
                && in_array($input->type(), ['string', 'formatted_content'], true)
                && !is_string($value)
            ) {
                $errors[] = $this->error(
                    sprintf('Value for Input "%s" must be a string.', $targetKey),
                    $objectId,
                    $object->contentType(),
                    $compositionId,
                    [
                        'target_path' => $path,
                        'node_id' => $node->id(),
                        'input_id' => $input->id(),
                        'source_field' => $source,
                    ],
                );

                continue;
            }

            $resolved[] = new ResolvedNodeInput(
                $path,
                $node->id(),
                $input->id(),
                $value,
                $sourceField,
            );
        }

        $this->collectUnmappedInputs(
            $root,
            '',
            $mappedTargets,
            $objectId,
            $object->contentType(),
            $compositionId,
            $resolved,
            $errors,
        );

        return new ContentCompositionMappingResult(
            $objectId,
            $object->contentType(),
            $compositionId,
            $resolved,
            $errors,
        );
    }

    /**
     * @param array<string, bool> $mappedTargets
     * @param list<ResolvedNodeInput> $resolved
     * @param list<DiagnosticEntry> $errors
     */
    private function collectUnmappedInputs(
        TemplateNode $parent,
        string $prefix,
        array $mappedTargets,
        string $objectId,
        string $contentType,
        string $compositionId,
        array &$resolved,
        array &$errors,
    ): void {
        foreach ($parent->children() as $child) {
            $path = $prefix === ''
                ? $child->id()
                : $prefix . '/' . $child->id();

            if ($child->nodeId() !== null) {
                $node = $this->nodes->find($child->nodeId());

                if ($node !== null) {
                    foreach ($node->inputs() as $input) {
                        $targetKey = $path . ':' . $input->id();

                        if (isset($mappedTargets[$targetKey])) {
                            continue;
                        }

                        if ($input->hasDefault()) {
                            $value = $input->default();

                            if ($value === null && !$input->nullable()) {
                                $errors[] = $this->error(
                                    sprintf('Default null is not allowed for Input "%s".', $targetKey),
                                    $objectId,
                                    $contentType,
                                    $compositionId,
                                    [
                                        'target_path' => $path,
                                        'node_id' => $node->id(),
                                        'input_id' => $input->id(),
                                    ],
                                );
                            } elseif (
                                $value !== null
                                && in_array($input->type(), ['string', 'formatted_content'], true)
                                && !is_string($value)
                            ) {
                                $errors[] = $this->error(
                                    sprintf('Default for Input "%s" must be a string.', $targetKey),
                                    $objectId,
                                    $contentType,
                                    $compositionId,
                                    [
                                        'target_path' => $path,
                                        'node_id' => $node->id(),
                                        'input_id' => $input->id(),
                                    ],
                                );
                            } else {
                                $resolved[] = new ResolvedNodeInput(
                                    $path,
                                    $node->id(),
                                    $input->id(),
                                    $value,
                                    null,
                                );
                            }
                        } elseif ($input->required()) {
                            $errors[] = $this->error(
                                sprintf('Required Input "%s" has no Mapping or default.', $targetKey),
                                $objectId,
                                $contentType,
                                $compositionId,
                                [
                                    'target_path' => $path,
                                    'node_id' => $node->id(),
                                    'input_id' => $input->id(),
                                ],
                            );
                        }
                    }
                }
            }

            $this->collectUnmappedInputs(
                $child,
                $path,
                $mappedTargets,
                $objectId,
                $contentType,
                $compositionId,
                $resolved,
                $errors,
            );
        }
    }

    /**
     * @param list<string> $path
     */
    private function findTarget(
        TemplateNode $root,
        array $path,
    ): ?TemplateNode {
        $children = $root->children();
        $target = null;

        foreach ($path as $segment) {
            $target = null;

            foreach ($children as $child) {
                if ($child->id() === $segment) {
                    $target = $child;

                    break;
                }
            }

            if ($target === null) {
                return null;
            }

            $children = $target->children();
        }

        return $target;
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function error(
        string $message,
        string $objectId,
        ?string $contentType,
        ?string $compositionId,
        array $extra = [],
    ): DiagnosticEntry {
        return new DiagnosticEntry(
            DiagnosticLevel::ERROR,
            $message,
            new DiagnosticContext([
                'object_id' => $objectId,
                'content_type' => $contentType,
                'composition_id' => $compositionId,
            ] + $extra),
            $extra,
            new \DateTimeImmutable(),
        );
    }
}