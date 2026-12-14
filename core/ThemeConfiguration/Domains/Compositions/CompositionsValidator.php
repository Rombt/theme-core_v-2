<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions;

use RuntimeException;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainValidatorInterface;
use Rombt\ThemeCore\Resources\ComponentResourcePathResolver;

final readonly class CompositionsValidator implements DomainValidatorInterface
{
    public function validate(ConfigurationDomain $domain): void
    {
        $configuration = $domain->configuration();

        if (!$configuration instanceof CompositionsConfiguration) {
            throw new RuntimeException(
                sprintf('Expected %s, got %s.', CompositionsConfiguration::class, $configuration::class),
            );
        }

        $destinations = [];

        foreach ($configuration->compositions() as $id => $definition) {
            if (!is_array($definition)) {
                continue;
            }

            $resource = $definition['resource'] ?? null;

            if ($resource !== null) {
                if (!is_string($resource)) {
                    throw new RuntimeException(
                        sprintf('Composition "%s" resource must be a string or null.', $id),
                    );
                }

                ComponentResourcePathResolver::validateResourceId($resource);
            }

            if (array_key_exists('destination', $definition)) {
                $destination = $definition['destination'];

                if (($definition['rendering'] ?? null) !== 'template-part') {
                    throw new RuntimeException(
                        sprintf('Composition "%s" can declare destination only when rendering is "template-part".', $id),
                    );
                }

                if (
                    !is_string($destination)
                    || preg_match(
                        '/\\A(?:[a-zA-Z0-9][a-zA-Z0-9._-]*\\/)*[a-zA-Z0-9][a-zA-Z0-9._-]*\\.php\\z/',
                        $destination,
                    ) !== 1
                ) {
                    throw new RuntimeException(
                        sprintf('Composition "%s" destination must be a relative PHP path inside the generated theme.', $id),
                    );
                }

                $destinationKey = strtolower($destination);

                if (isset($destinations[$destinationKey])) {
                    throw new RuntimeException(
                        sprintf('Composition destination "%s" conflicts with the destination declared by "%s" on this filesystem.', $destination, $destinations[$destinationKey]),
                    );
                }

                $destinations[$destinationKey] = (string) $id;
            }

            if (!array_key_exists('page_template', $definition)) {
                continue;
            }

            $pageTemplate = $definition['page_template'];

            if (!is_array($pageTemplate)) {
                throw new RuntimeException(
                    sprintf('Composition "%s" page_template must be an array.', $id),
                );
            }

            if (
                ($definition['type'] ?? null) !== 'template'
                || ($definition['rendering'] ?? null) !== 'template'
            ) {
                throw new RuntimeException(
                    sprintf('Composition "%s" can declare page_template only when type and rendering are both "template".', $id),
                );
            }

            $name = $pageTemplate['name'] ?? null;
            $file = $pageTemplate['file'] ?? null;

            if (
                !is_string($name)
                || trim($name) === ''
                || preg_match('/[\x00-\x1F\x7F]|\*\//', $name) === 1
            ) {
                throw new RuntimeException(
                    sprintf('Composition "%s" page_template.name must be a non-empty single-line WordPress template name.', $id),
                );
            }

            if (
                !is_string($file)
                || preg_match(
                    '/\Apage-templates\/(?:[a-zA-Z0-9][a-zA-Z0-9._-]*\/)*[a-zA-Z0-9][a-zA-Z0-9._-]*\.php\z/',
                    $file,
                ) !== 1
            ) {
                throw new RuntimeException(
                    sprintf('Composition "%s" page_template.file must be a relative PHP path below page-templates/.', $id),
                );
            }

            $destinationKey = strtolower($file);

            if (isset($destinations[$destinationKey])) {
                throw new RuntimeException(
                    sprintf('Page Template destination "%s" conflicts with the destination declared by "%s" on this filesystem.', $file, $destinations[$destinationKey]),
                );
            }

            $destinations[$destinationKey] = (string) $id;
        }
    }
}
