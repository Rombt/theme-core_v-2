<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Provisioning\Configuration;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ConfigurationDomainInterface;

final readonly class ProvisioningDefinitionsConfiguration implements ConfigurationDomainInterface
{
    /** @var array<string, array{content_object: string, slug: string, status: string}> */
    private array $pages;

    /** @param array<string, mixed> $data */
    public function __construct(array $data)
    {
        if (array_diff(array_keys($data), ['pages']) !== [] || !is_array($data['pages'] ?? null)) {
            throw new InvalidArgumentException('Provisioning Definitions require only a pages map.');
        }

        $pages = [];
        foreach ($data['pages'] as $pageId => $definition) {
            if (!is_string($pageId) || !is_array($definition)) {
                throw new InvalidArgumentException('Each Provisioning page must be an identified definition.');
            }

            if (array_diff(array_keys($definition), ['content_object', 'slug', 'status']) !== []) {
                throw new InvalidArgumentException(sprintf('Provisioning page "%s" contains unsupported keys.', $pageId));
            }

            foreach (['content_object', 'slug', 'status'] as $required) {
                if (!is_string($definition[$required] ?? null)) {
                    throw new InvalidArgumentException(sprintf('Provisioning page "%s" requires string "%s".', $pageId, $required));
                }
            }

            $pages[$pageId] = [
                'content_object' => $definition['content_object'],
                'slug' => $definition['slug'],
                'status' => $definition['status'],
            ];
        }

        $this->pages = $pages;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self { return new self($data); }

    /** @return array<string, array{content_object: string, slug: string, status: string}> */
    public function pages(): array { return $this->pages; }
}
