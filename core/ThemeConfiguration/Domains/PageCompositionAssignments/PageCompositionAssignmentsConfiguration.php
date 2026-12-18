<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments;

use Rombt\ThemeCore\ThemeConfiguration\Contracts\ConfigurationDomainInterface;

final readonly class PageCompositionAssignmentsConfiguration implements ConfigurationDomainInterface
{
    private string $contentPackage;

    /** @var array<string, string> */
    private array $assignments;

    public function __construct(array $data)
    {
        if (array_diff(array_keys($data), ['content_package', 'assignments']) !== []) {
            throw new \InvalidArgumentException(
                'Unknown Page Composition Assignments configuration key.',
            );
        }

        $package = $data['content_package'] ?? null;
        $assignments = $data['assignments'] ?? null;

        if (!is_string($package) || !is_array($assignments)) {
            throw new \InvalidArgumentException(
                'Page Composition Assignments require content_package and assignments.',
            );
        }

        if (preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\z/', $package) !== 1) {
            throw new \InvalidArgumentException(
                sprintf('Invalid Content Configuration Package ID "%s".', $package),
            );
        }
        $normalized = [];

        foreach ($assignments as $objectId => $entry) {
            if (
                !is_string($objectId)
                || preg_match('/\A[a-z][a-z0-9_-]*\z/', $objectId) !== 1
                || !is_array($entry)
                || !is_string($entry['composition'] ?? null)
                || trim($entry['composition']) === ''
            ) {
                throw new \InvalidArgumentException(
                    'Each assignment must map a valid object_id to a composition ID.',
                );
            }

            if (array_diff(array_keys($entry), ['composition']) !== []) {
                throw new \InvalidArgumentException(
                    sprintf('Assignment "%s" contains unknown keys.', $objectId),
                );
            }

            $normalized[$objectId] = $entry['composition'];
        }

        $this->contentPackage = $package;
        $this->assignments = $normalized;
    }

    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function contentPackage(): string
    {
        return $this->contentPackage;
    }

    /** @return array<string, string> */
    public function assignments(): array
    {
        return $this->assignments;
    }
}