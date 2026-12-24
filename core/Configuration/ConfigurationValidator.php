<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Configuration;

use Rombt\ThemeCore\Configuration\Exception\InvalidConfigurationException;

final class ConfigurationValidator
{
    public function __construct(
        private readonly ConfigurationSchema $schema,
    ) {
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public function validate(array $configuration): void
    {
        /** @var array<string, array{
         *     required: bool,
         *     fields: array<string, array{
         *         type: string,
         *         required?: bool,
         *         default?: mixed
         *     }>
         * }> $rules
         */
        $rules = $this->schema->rules();

        foreach ($rules as $section => $rule) {
            $required = $rule['required'];

            if (
                $required
                && !array_key_exists($section, $configuration)
            ) {
                throw new InvalidConfigurationException(
                    sprintf(
                        'Required configuration section [%s] is missing.',
                        $section
                    )
                );
            }

            $sectionConfig = $configuration[$section] ?? [];

            if (!is_array($sectionConfig)) {
                $sectionConfig = [];
            }

            foreach ($rule['fields'] as $field => $fieldRules) {
                $fieldRequired = $fieldRules['required'] ?? false;

                if (
                    $fieldRequired
                    && !array_key_exists($field, $sectionConfig)
                ) {
                    throw new InvalidConfigurationException(
                        sprintf(
                            'Required configuration field [%s.%s] is missing.',
                            $section,
                            $field
                        )
                    );
                }

                if (!array_key_exists($field, $sectionConfig)) {
                    continue;
                }

                $value = $sectionConfig[$field];
                $type = $fieldRules['type'];

                if ($type === 'string' && !is_string($value)) {
                    throw new InvalidConfigurationException(
                        sprintf(
                            'Configuration field [%s.%s] must be string.',
                            $section,
                            $field
                        )
                    );
                }

                if ($type === 'bool' && !is_bool($value)) {
                    throw new InvalidConfigurationException(
                        sprintf(
                            'Configuration field [%s.%s] must be bool.',
                            $section,
                            $field
                        )
                    );
                }

                if ($type === 'array' && !is_array($value)) {
                    throw new InvalidConfigurationException(
                        sprintf(
                            'Configuration field [%s.%s] must be array.',
                            $section,
                            $field,
                        )
                    );
                }

                if ($type === 'output') {
                    $this->validateOutput(
                        $section,
                        $field,
                        $value,
                    );
                }
            }
        }

        if (array_key_exists('testing', $configuration) && !is_array($configuration['testing'])) {
            throw new InvalidConfigurationException('Configuration section [testing] must be array.');
        }

        $testing = $configuration['testing'] ?? null;
        if (is_array($testing) && array_key_exists('package_sources', $testing)) {
            if (!is_array($testing['package_sources'])) {
                throw new InvalidConfigurationException('Configuration field [testing.package_sources] must be array.');
            }

            foreach ($testing['package_sources'] as $type => $source) {
                if (!in_array($type, ['theme', 'content', 'provisioning'], true) || !is_array($source)) {
                    throw new InvalidConfigurationException(sprintf('Configuration field [testing.package_sources.%s] must be a supported package source array.', (string) $type));
                }

                $allowed = $type === 'theme' ? ['packages_path', 'package'] : ['packages_path'];
                foreach ($source as $field => $value) {
                    if (!in_array($field, $allowed, true)) {
                        throw new InvalidConfigurationException(sprintf('Configuration field [testing.package_sources.%s.%s] is not supported.', $type, (string) $field));
                    }

                    // Null means that no explicit override was configured.
                    if ($value === null) {
                        continue;
                    }

                    if (!is_string($value) || trim($value) === '') {
                        throw new InvalidConfigurationException(sprintf('Configuration field [testing.package_sources.%s.%s] must be a non-empty string or null.', $type, (string) $field));
                    }
                }
            }

            $themeSource = $testing['package_sources']['theme'] ?? [];
            if (
                is_array($themeSource)
                && ($themeSource['package'] ?? null) !== null
                && ($themeSource['packages_path'] ?? null) === null
            ) {
                throw new InvalidConfigurationException(
                    'Configuration field [testing.package_sources.theme.package] requires testing.package_sources.theme.packages_path.',
                );
            }
        }
    }

    /**
     * @param mixed $value
     */
    private function validateOutput(
        string $section,
        string $field,
        mixed $value,
    ): void {
        if (!is_array($value)) {
            throw new InvalidConfigurationException(
                sprintf(
                    'Configuration field [%s.%s] must be array.',
                    $section,
                    $field,
                )
            );
        }

        $types = ['relative', 'absolute', 'base'];

        $defined = array_intersect(
            array_keys($value),
            $types,
        );

        if (count($defined) !== 1) {
            throw new InvalidConfigurationException(
                sprintf(
                    'Configuration field [%s.%s] must define exactly one of: relative, absolute, base.',
                    $section,
                    $field,
                )
            );
        }

        $type = $defined[0];

        if (!is_string($value[$type])) {
            throw new InvalidConfigurationException(
                sprintf(
                    'Configuration field [%s.%s.%s] must be string.',
                    $section,
                    $field,
                    $type,
                )
            );
        }

        if ($type !== 'base') {
            return;
        }

        if (
            !array_key_exists('path', $value)
            || !is_string($value['path'])
        ) {
            throw new InvalidConfigurationException(
                sprintf(
                    'Configuration field [%s.%s.path] must be string.',
                    $section,
                    $field,
                )
            );
        }
    }
}
