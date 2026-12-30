<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\ComponentLibrary;

use InvalidArgumentException;

final readonly class ComponentLibraryDescriptor
{
    /**
     * @param list<CategoryDescriptor> $categories
     * @param list<BlockDescriptor> $blocks
     * @param list<VariantDescriptor> $variants
     */
    private function __construct(
        public ContractVersion $contractVersion,
        public Identifier $id,
        public string $name,
        public ?string $description,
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

        $categories = self::definitions($data, 'categories', CategoryDescriptor::class);
        $categoryIds = [];
        foreach ($categories as $category) {
            if (isset($categoryIds[$category->id->value])) {
                throw new InvalidArgumentException(sprintf('Duplicate category ID "%s".', $category->id->value));
            }
            $categoryIds[$category->id->value] = true;
        }

        $blocks = self::definitions($data, 'blocks', BlockDescriptor::class);
        $blockIds = [];
        foreach ($blocks as $block) {
            if (isset($blockIds[$block->id->value])) {
                throw new InvalidArgumentException(sprintf('Duplicate block ID "%s".', $block->id->value));
            }
            $blockIds[$block->id->value] = true;

            $categoryId = $block->categoryId;
            {
                if (!isset($categoryIds[$categoryId->value])) {
                    throw new InvalidArgumentException(sprintf(
                        'Block "%s" references unknown category "%s".',
                        $block->id->value,
                        $categoryId->value,
                    ));
                }
            }
        }

        $variants = self::definitions($data, 'variants', VariantDescriptor::class);
        $variantIds = [];
        foreach ($variants as $variant) {
            $blockId = $variant->blockId->value;
            if (!isset($blockIds[$blockId])) {
                throw new InvalidArgumentException(sprintf(
                    'Variant "%s" references unknown block "%s".',
                    $variant->id->value,
                    $blockId,
                ));
            }
            $variantIds[$blockId] ??= [];
            if (isset($variantIds[$blockId][$variant->id->value])) {
                throw new InvalidArgumentException(sprintf(
                    'Duplicate variant ID "%s" within block "%s".',
                    $variant->id->value,
                    $blockId,
                ));
            }
            $variantIds[$blockId][$variant->id->value] = true;
        }

        return new self(
            $version,
            Identifier::fromString(self::requiredString($data, 'id')),
            self::requiredString($data, 'name'),
            self::optionalString($data, 'description'),
            self::status($data),
            $categories,
            $blocks,
            $variants,
        );
    }

    /**
     * @template T of CategoryDescriptor|BlockDescriptor|VariantDescriptor
     * @param array<string, mixed> $data
     * @param class-string<T> $class
     * @return list<T>
     */
    private static function definitions(array $data, string $key, string $class): array
    {
        $value = $data[$key] ?? [];
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException(sprintf('Library "%s" must be a list.', $key));
        }

        $definitions = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException(sprintf('Library "%s" entries must be arrays.', $key));
            }
            $definitions[] = $class::fromArray($item);
        }
        return $definitions;
    }

    /** @param array<string, mixed> $data @param list<string> $allowed */
    private static function assertKeys(array $data, array $allowed, string $context): void
    {
        $unknown = array_diff(array_keys($data), $allowed);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('Unknown %s fields: %s.', $context, implode(', ', $unknown)));
        }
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
        if (!array_key_exists($key, $data)) {
            return null;
        }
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
}
