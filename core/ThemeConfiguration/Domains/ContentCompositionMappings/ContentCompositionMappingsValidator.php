<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings;

use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainValidatorInterface;

final readonly class ContentCompositionMappingsValidator implements DomainValidatorInterface
{
    public function validate(ConfigurationDomain $domain): void
    {
        $configuration = $domain->configuration();

        if (!$configuration instanceof ContentCompositionMappingsConfiguration) {
            throw new \RuntimeException(
                'Invalid Content Composition Mappings configuration.',
            );
        }

        foreach ($configuration->mappings() as $packageId => $types) {
            if (!is_string($packageId) || !is_array($types)) {
                throw new \InvalidArgumentException(
                    'Mappings must be scoped by Content Configuration Package ID.',
                );
            }

            if (preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\z/', $packageId) !== 1) {
                throw new \InvalidArgumentException(
                    sprintf('Invalid Content Configuration Package ID "%s".', $packageId),
                );
            }

            foreach ($types as $type => $compositions) {
                if (!is_string($type) || trim($type) === '' || !is_array($compositions)) {
                    throw new \InvalidArgumentException(
                        'Mappings must be indexed by Content Type and Composition IDs.',
                    );
                }

                foreach ($compositions as $composition => $rules) {
                    if (
                        !is_string($composition)
                        || trim($composition) === ''
                        || !is_array($rules)
                    ) {
                        throw new \InvalidArgumentException(
                            'Each Content Type / Composition mapping must be an array of rules.',
                        );
                    }

                    $targets = [];

                    foreach ($rules as $rule) {
                        if (
                            !is_array($rule)
                            || !is_string($rule['source'] ?? null)
                            || trim($rule['source']) === ''
                            || !is_array($rule['target'] ?? null)
                        ) {
                            throw new \InvalidArgumentException(
                                'Each mapping rule requires source and target.',
                            );
                        }

                        $target = $rule['target'];

                        if (array_diff(array_keys($target), ['path', 'input']) !== []) {
                            throw new \InvalidArgumentException(
                                'Mapping target contains unknown keys.',
                            );
                        }

                        $path = $target['path'] ?? null;
                        $input = $target['input'] ?? null;

                        if (
                            !is_array($path)
                            || !array_is_list($path)
                            || $path === []
                            || !is_string($input)
                            || trim($input) === ''
                        ) {
                            throw new \InvalidArgumentException(
                                'Mapping target requires a non-empty path and input ID.',
                            );
                        }

                        foreach ($path as $segment) {
                            if (!is_string($segment) || trim($segment) === '') {
                                throw new \InvalidArgumentException(
                                    'Mapping target path segments must be non-empty strings.',
                                );
                            }
                        }

                        $key = json_encode([$path, $input], JSON_THROW_ON_ERROR);

                        if (isset($targets[$key])) {
                            throw new \InvalidArgumentException(
                                'Multiple mapping rules target the same Node Input.',
                            );
                        }

                        $targets[$key] = true;

                        if (array_diff(array_keys($rule), ['source', 'target', 'default']) !== []) {
                            throw new \InvalidArgumentException(
                                'Mapping rule contains unknown keys.',
                            );
                        }
                    }
                }
            }
        }
    }
}