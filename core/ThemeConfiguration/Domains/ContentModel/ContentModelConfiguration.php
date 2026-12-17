<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ConfigurationDomainInterface;

final readonly class ContentModelConfiguration implements ConfigurationDomainInterface
{
    /**
     * @param array<string, array<string, mixed>> $contentTypes
     * @param array<string, array<string, mixed>> $relationships
     */
    public function __construct(
        private array $contentTypes,
        private array $relationships,
    ) {
    }

    /** @param array<string, mixed> $configuration */
    public static function fromArray(array $configuration): self
    {
        $unknown = array_diff(array_keys($configuration), ['content_types', 'relationships']);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('Unknown Content Model key "%s".', (string) reset($unknown)));
        }

        foreach (['content_types', 'relationships'] as $key) {
            if (!array_key_exists($key, $configuration) || !is_array($configuration[$key])) {
                throw new InvalidArgumentException(sprintf('Content Model field "%s" must be an array.', $key));
            }
        }

        return new self($configuration['content_types'], $configuration['relationships']);
    }

    /** @return array<string, array<string, mixed>> */
    public function contentTypes(): array { return $this->contentTypes; }

    /** @return array<string, array<string, mixed>> */
    public function relationships(): array { return $this->relationships; }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['content_types' => $this->contentTypes, 'relationships' => $this->relationships];
    }
}
