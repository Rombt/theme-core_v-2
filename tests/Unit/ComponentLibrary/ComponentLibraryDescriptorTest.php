<?php

declare(strict_types=1);

namespace Tests\Unit\ComponentLibrary;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryDescriptor;
use Rombt\ThemeCore\ComponentLibrary\ReadinessStatus;

final class ComponentLibraryDescriptorTest extends TestCase
{
    /** @return array<string, mixed> */
    private function validDescriptor(): array
    {
        return [
            'contract_version' => '1.0',
            'id' => 'general',
            'name' => 'General components',
            'status' => 'ready',
            'categories' => [['id' => 'layout', 'name' => 'Layout']],
            'blocks' => [[
                'id' => 'hero',
                'name' => 'Hero',
                'status' => 'ready',
                'category_ids' => ['layout'],
                'node' => 'hero',
            ]],
            'variants' => [['id' => 'classic', 'block_id' => 'hero', 'name' => 'Classic']],
        ];
    }

    public function testCreatesDescriptorFromValidData(): void
    {
        $descriptor = ComponentLibraryDescriptor::fromArray($this->validDescriptor());
        self::assertSame('general', $descriptor->id->value);
        self::assertSame(ReadinessStatus::READY, $descriptor->status);
        self::assertSame('hero', $descriptor->blocks[0]['id']);
    }

    public function testRejectsUnsupportedContractVersion(): void
    {
        $data = $this->validDescriptor();
        $data['contract_version'] = '2.0';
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

    public function testRejectsDuplicateBlockIdsAcrossCategories(): void
    {
        $data = $this->validDescriptor();
        $data['categories'][] = ['id' => 'content', 'name' => 'Content'];
        $data['blocks'][] = [
            'id' => 'hero', 'name' => 'Duplicate', 'status' => 'ready',
            'category_ids' => ['content'], 'node' => 'hero',
        ];
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsUnknownCategoryReference(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['category_ids'] = ['missing'];
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsUnsafeResourceReference(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['resources'] = ['../../outside'];
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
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
    public function testRejectsWindowsAbsoluteResourceReference(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['resources'] = ['C:/outside/file'];
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

    public function testRejectsEmptyImplementationReference(): void
    {
        $data = $this->validDescriptor();
        $data['blocks'][0]['node'] = '';
        $this->expectException(InvalidArgumentException::class);
        ComponentLibraryDescriptor::fromArray($data);
    }

}
