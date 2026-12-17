<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions;

use InvalidArgumentException;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ConfigurationDomainInterface;

final readonly class PlatformExtensionsConfiguration implements ConfigurationDomainInterface
{
    /** @param array<string, array<string, mixed>> $platforms */
    public function __construct(private array $platforms)
    {
    }

    /** @param array<string, mixed> $configuration */
    public static function fromArray(array $configuration): self
    {
        $unknown = array_diff(array_keys($configuration), ['platforms']);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('Unknown Platform Extensions key "%s".', (string) reset($unknown)));
        }

        if (!array_key_exists('platforms', $configuration) || !is_array($configuration['platforms'])) {
            throw new InvalidArgumentException('Platform Extensions field "platforms" must be an array.');
        }

        return new self($configuration['platforms']);
    }

    /** @return array<string, array<string, mixed>> */
    public function platforms(): array { return $this->platforms; }

    /** @return array<string, mixed> */
    public function toArray(): array { return ['platforms' => $this->platforms]; }
}
