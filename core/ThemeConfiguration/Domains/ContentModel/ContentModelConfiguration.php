<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ConfigurationDomainInterface;

final readonly class ContentModelConfiguration implements ConfigurationDomainInterface
{
    /**
     * @param array<string, array<string, mixed>> $contentTypes
     */
    public function __construct(private array $contentTypes)
    {
    }

    /** @param array<string, mixed> $configuration */
    public static function fromArray(array $configuration): self
    {
        $unknown = array_diff(array_keys($configuration), ['content_types']);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('Unknown Content Model key "%s".', (string) reset($unknown)));
        }

        if (!array_key_exists('content_types', $configuration) || !is_array($configuration['content_types'])) {
            throw new InvalidArgumentException('Content Model field "content_types" must be an array.');
        }

        return new self($configuration['content_types']);
    }

    /** @return array<string, array<string, mixed>> */
    public function contentTypes(): array
    {
        return $this->contentTypes;
    }

    /**
     * Returns relationships indexed by their qualified Content Type ID.
     *
     * @return array<string, array<string, mixed>>
     */
    public function relationships(): array
    {
        $relationships = [];

        foreach ($this->contentTypes as $typeId => $type) {
            foreach (($type['relationships'] ?? []) as $relationshipId => $relationship) {
                $relationships[$typeId . '.' . $relationshipId] = $relationship;
            }
        }

        return $relationships;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['content_types' => $this->contentTypes];
    }
}
