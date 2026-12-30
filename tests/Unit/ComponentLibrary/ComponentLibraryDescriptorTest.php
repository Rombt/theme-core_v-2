<?php

declare(strict_types=1);

namespace Tests\Unit\ComponentLibrary;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\BlockDescriptor;
use Rombt\ThemeCore\ComponentLibrary\CategoryDescriptor;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDescriptor;
use Rombt\ThemeCore\ComponentLibrary\ReadinessStatus;
use Rombt\ThemeCore\ComponentLibrary\ResourceReference;
use Rombt\ThemeCore\ComponentLibrary\VariantDescriptor;

final class ComponentLibraryDescriptorTest extends TestCase
{
    /** @return array<string, mixed> */
    private function validDescriptor(): array
    {
        return [
            'contract_version' => '2.0',
            'id' => 'general',
            'name' => 'General components',
            'status' => 'ready',
            'categories' => [['id' => 'layout', 'name' => 'Layout']],
            'blocks' => [[
                'id' => 'hero',
                'name' => 'Hero',
                'status' => 'ready',
                'category_id' => 'layout',
                'node' => 'hero',
                'resources' => ['components/hero'],
            ]],
            'variants' => [['id' => 'classic', 'block_id' => 'hero', 'name' => 'Classic']],
        ];
    }

    public function testCreatesFullyTypedDescriptor(): void
    {
        $descriptor = ComponentLibraryDescriptor::fromArray($this->validDescriptor());

        self::assertInstanceOf(CategoryDescriptor::class, $descriptor->categories[0]);
        self::assertInstanceOf(BlockDescriptor::class, $descriptor->blocks[0]);
        self::assertInstanceOf(VariantDescriptor::class, $descriptor->variants[0]);
        self::assertSame('general', $descriptor->id->value);
        self::assertSame(ReadinessStatus::READY, $descriptor->status);
        self::assertSame('hero', $descriptor->blocks[0]->id->value);
        self::assertSame('layout', $descriptor->blocks[0]->categoryId->value);
        self::assertSame('components/hero', $descriptor->blocks[0]->resources[0]->value);
        self::assertNull($descriptor->variants[0]->status);
    }

    public function testAcceptsOptionalVariantStatus(): void
    {
        $data = $this->validDescriptor();
        $data['variants'][0]['status'] = 'experimental';
        self::assertSame(
            ReadinessStatus::EXPERIMENTAL,
            ComponentLibraryDescriptor::fromArray($data)->variants[0]->status,
        );
    }

    public function testRejectsUnsupportedContractVersion(): void
    {
        $data = $this->validDescriptor();
        $data['contract_version'] = '3.0';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsMalformedContractVersion(): void
    {
        $data = $this->validDescriptor();
        $data['contract_version'] = '1';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsUnknownStatus(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['status'] = 'published';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsUnknownLibraryFields(): void
    {
        $data = $this->validDescriptor();
        $data['unexpected'] = true;
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsMissingLibraryStatus(): void
    {
        $data = $this->validDescriptor();
        unset($data['status']);
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsInvalidLibraryIdentifier(): void
    {
        $data = $this->validDescriptor();
        $data['id'] = 'Invalid ID';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsDuplicateCategoryIds(): void
    {
        $data = $this->validDescriptor();
        $data['categories'][] = ['id' => 'layout', 'name' => 'Duplicate'];
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsDuplicateBlockIdsAcrossCategories(): void
    {
        $data = $this->validDescriptor();
        $data['categories'][] = ['id' => 'content', 'name' => 'Content'];
        $data['blocks'][] = [
            'id' => 'hero', 'name' => 'Duplicate', 'status' => 'ready',
            'category_id' => 'content', 'node' => 'hero',
        ];
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsLegacyCategoryIdsField(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['category_ids'] = ['layout'];
        unset($data['blocks'][0]['category_id']);
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsMissingCategoryReference(): void
    {
        $data = $this->validDescriptor();
        unset($data['blocks'][0]['category_id']);
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsUnknownCategoryReference(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['category_id'] = 'missing';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsNonStringCategoryReferenceOnBlock(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['category_id'] = ['layout', 'content'];
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsMissingBlockStatus(): void
    {
        $data = $this->validDescriptor();
        unset($data['blocks'][0]['status']);
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testAcceptsBlockWithoutNodeOrCompositionForTemporaryDemoOnlyMode(): void
    {
        $data = $this->validDescriptor();
        unset($data['blocks'][0]['node']);

        $block = ComponentLibraryDescriptor::fromArray($data)->blocks[0];

        self::assertNull($block->node);
        self::assertNull($block->composition);
    }

    public function testRejectsInvalidNodeReference(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['node'] = '../outside';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testAcceptsCompositionReference(): void
    {
        $data = $this->validDescriptor();
        unset($data['blocks'][0]['node']);
        $data['blocks'][0]['composition'] = 'hero-classic';
        self::assertSame(
            'hero-classic',
            ComponentLibraryDescriptor::fromArray($data)->blocks[0]->composition?->value,
        );
    }

    public function testRejectsInvalidResourceReferences(): void
    {
        foreach (['', '../outside', 'a/../b', '/absolute', 'C:/outside', "a\\b", 'a//b', './a'] as $resource) {
            try {
                ResourceReference::fromString($resource);
                self::fail(sprintf('Resource reference "%s" should be rejected.', $resource));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAcceptsNestedResourceReference(): void
    {
        self::assertSame('components/header', ResourceReference::fromString('components/header')->value);
    }

    public function testRejectsUnknownVariantBlock(): void
    {
        $data = $this->validDescriptor();
        $data['variants'][0]['block_id'] = 'missing';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsDuplicateVariantIdsWithinBlock(): void
    {
        $data = $this->validDescriptor();
        $data['variants'][] = ['id' => 'classic', 'block_id' => 'hero', 'name' => 'Duplicate'];
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testAllowsSameVariantIdForDifferentBlocks(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][] = [
            'id' => 'footer', 'name' => 'Footer', 'status' => 'ready',
            'category_id' => 'layout', 'node' => 'footer',
        ];
        $data['variants'][] = ['id' => 'classic', 'block_id' => 'footer', 'name' => 'Classic'];
        self::assertCount(2, ComponentLibraryDescriptor::fromArray($data)->variants);
    }

    public function testRejectsInvalidVariantStatus(): void
    {
        $data = $this->validDescriptor();
        $data['variants'][0]['status'] = 'published';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsUnknownEntityFields(): void
    {
        $data = $this->validDescriptor();
        $data['categories'][0]['extra'] = true;
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testAllowsEmptyCollections(): void
    {
        $data = $this->validDescriptor();
        $data['categories'] = [];
        $data['blocks'] = [];
        $data['variants'] = [];
        self::assertCount(0, ComponentLibraryDescriptor::fromArray($data)->blocks);
    }
}
