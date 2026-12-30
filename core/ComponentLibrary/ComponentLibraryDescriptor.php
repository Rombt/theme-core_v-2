<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class ComponentLibraryDescriptor
{
    /** @param list<array<string, mixed>> $categories
     *  @param list<array<string, mixed>> $blocks
     *  @param list<array<string, mixed>> $variants
     */
    private function __construct(
        public ContractVersion $contractVersion,
        public Identifier $id,
        public string $name,
        public string $description,
        public ReadinessStatus $status,
        public array $categories,
        public array $blocks,
        public array $variants,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        self::assertKeys($data, ['contract_version', 'id', 'name', 'description', 'status', 'categories', 'blocks', 'variants'], 'library');
        $version = ContractVersion::fromString(self::requiredString($data, 'contract_version'));
        if (!$version->isSupported()) {
            throw new InvalidArgumentException(sprintf('Unsupported contract version "%s".', $version->value()));
        }

        $categories = self::definitions($data, 'categories');
        $blocks = self::definitions($data, 'blocks');
        $variants = self::definitions($data, 'variants');
        $categoryIds = [];

        foreach ($categories as $category) {
            self::assertKeys($category, ['id', 'name', 'description'], 'category');
            $id = Identifier::fromString(self::requiredString($category, 'id'))->value;
            self::unique($categoryIds, $id, 'category');
            self::requiredString($category, 'name');
            self::optionalString($category, 'description');
        }

        $blockIds = [];
        foreach ($blocks as $block) {
            self::assertKeys($block, ['id', 'name', 'description', 'status', 'category_ids', 'node', 'composition', 'resources'], 'block');
            $id = Identifier::fromString(self::requiredString($block, 'id'))->value;
            self::unique($blockIds, $id, 'block');
            self::requiredString($block, 'name');
            self::optionalString($block, 'description');
            self::status($block);
            $refs = $block['category_ids'] ?? null;
            if (!is_array($refs) || !array_is_list($refs) || $refs === []) {
                throw new InvalidArgumentException(sprintf('Block "%s" requires category_ids.', $id));
            }
            foreach ($refs as $ref) {
                if (!is_string($ref) || !isset($categoryIds[$ref])) {
                    throw new InvalidArgumentException(sprintf('Block "%s" references an unknown category.', $id));
                }
            }
            $node = self::optionalString($block, 'node');
            $composition = self::optionalString($block, 'composition');
            if (($node !== null && trim($node) === '') || ($composition !== null && trim($composition) === '')) {
                throw new InvalidArgumentException(sprintf('Block "%s" has an empty implementation reference.', $id));
            }
            if ($node === null && $composition === null) {
                throw new InvalidArgumentException(sprintf('Block "%s" must reference a node or composition.', $id));
            }
            if (isset($block['resources'])) {
                if (!is_array($block['resources']) || !array_is_list($block['resources'])) {
                    throw new InvalidArgumentException(sprintf('Block "%s" resources must be a list.', $id));
                }
                foreach ($block['resources'] as $resource) {
                    if (
                        !is_string($resource)
                        || preg_match('/\\A[a-zA-Z0-9][a-zA-Z0-9._-]*(?:\\/[a-zA-Z0-9][a-zA-Z0-9._-]*)*\\z/', $resource) !== 1
                        || preg_match('/(?:^|\\/)\\.{1,2}(?:$|\\/)/', $resource) === 1
                    ) {
                        throw new InvalidArgumentException(sprintf('Block "%s" has an unsafe resource reference.', $id));
                    }
                }
            }
        }

        $variantIds = [];
        foreach ($variants as $variant) {
            self::assertKeys($variant, ['id', 'block_id', 'name', 'description', 'status'], 'variant');
            $id = Identifier::fromString(self::requiredString($variant, 'id'))->value;
            $blockId = self::requiredString($variant, 'block_id');
            if (!isset($blockIds[$blockId])) {
                throw new InvalidArgumentException(sprintf('Variant "%s" references an unknown block.', $id));
            }
            $variantIds[$blockId] ??= [];
            self::unique($variantIds[$blockId], $id, 'variant');
            self::requiredString($variant, 'name');
            self::optionalString($variant, 'description');
            if (array_key_exists('status', $variant)) {
                self::status($variant);
            }
        }

        return new self(
            $version,
            Identifier::fromString(self::requiredString($data, 'id')),
            self::requiredString($data, 'name'),
            self::optionalString($data, 'description') ?? '',
            self::status($data),
            $categories,
            $blocks,
            $variants,
        );
    }

    /** @param array<string, mixed> $data @return list<array<string, mixed>> */
    private static function definitions(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException(sprintf('Library "%s" must be a list.', $key));
        }
        foreach ($value as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException(sprintf('Library "%s" entries must be arrays.', $key));
            }
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function requiredString(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('"%s" must be a non-empty string.', $key));
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function optionalString(array $data, string $key): ?string
    {
        if (!array_key_exists($key, $data)) { return null; }
        if (!is_string($data[$key])) {
            throw new InvalidArgumentException(sprintf('"%s" must be a string.', $key));
        }
        return $data[$key];
    }

    /** @param array<string, mixed> $data */
    private static function status(array $data): ReadinessStatus
    {
        $value = self::requiredString($data, 'status');
        return ReadinessStatus::tryFrom($value)
            ?? throw new InvalidArgumentException(sprintf('Unknown readiness status "%s".', $value));
    }

    /** @param array<string, mixed> $data @param list<string> $allowed */
    private static function assertKeys(array $data, array $allowed, string $context): void
    {
        $unknown = array_diff(array_keys($data), $allowed);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('Unknown %s fields: %s.', $context, implode(', ', $unknown)));
        }
    }

    /** @param array<string, true> $seen */
    private static function unique(array &$seen, string $id, string $type): void
    {
        if (isset($seen[$id])) {
            throw new InvalidArgumentException(sprintf('Duplicate %s ID "%s".', $type, $id));
        }
        $seen[$id] = true;
    }
}
