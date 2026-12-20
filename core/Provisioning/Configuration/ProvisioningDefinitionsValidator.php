<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\DomainValidatorInterface;

final readonly class ProvisioningDefinitionsValidator implements DomainValidatorInterface
{
    public function validate(ConfigurationDomain $domain): void
    {
        $configuration = $domain->configuration();
        if (!$configuration instanceof ProvisioningDefinitionsConfiguration) {
            throw new InvalidArgumentException('Invalid Provisioning Definitions configuration.');
        }

        $seenContentObjects = [];
        foreach ($configuration->pages() as $pageId => $definition) {
            if (preg_match('/\A[a-z][a-z0-9_-]*\z/', $pageId) !== 1) {
                throw new InvalidArgumentException(sprintf('Provisioning page ID "%s" is invalid.', $pageId));
            }

            $contentObject = $definition['content_object'];
            if (preg_match('/\A[a-z][a-z0-9_-]*\z/', $contentObject) !== 1) {
                throw new InvalidArgumentException(sprintf('Provisioning page "%s" has an invalid Content Object reference.', $pageId));
            }
            if (isset($seenContentObjects[$contentObject])) {
                throw new InvalidArgumentException(sprintf('Content Object "%s" is declared by more than one Provisioning page.', $contentObject));
            }
            $seenContentObjects[$contentObject] = true;

            $slug = $definition['slug'];
            if (
                $slug === ''
                || trim($slug) !== $slug
                || str_contains($slug, '/')
                || str_contains($slug, '\\')
                || in_array($slug, ['.', '..'], true)
                || preg_match('/[\s?#\x00-\x1F]/u', $slug) !== 0
            ) {
                throw new InvalidArgumentException(sprintf('Provisioning page "%s" has an invalid slug.', $pageId));
            }

            if (!in_array($definition['status'], ['published', 'draft', 'unpublished'], true)) {
                throw new InvalidArgumentException(sprintf('Provisioning page "%s" has an unsupported status.', $pageId));
            }
        }

        $frontPage = $configuration->frontPage();
        if ($frontPage !== null && !isset($configuration->pages()[$frontPage])) {
            throw new InvalidArgumentException(sprintf('Provisioning front_page "%s" must reference a declared Provisioning page.', $frontPage));
        }
    }
}
