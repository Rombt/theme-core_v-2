<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Catalog;

use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalog;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryRegistration;

final class CatalogPresenter
{
    /**
     * @return list<array{
     *   key:string,package_id:string,id:string,name:string,description:?string,status:string,
     *   categories:list<array{id:string,name:string,description:?string}>,
     *   blocks:list<array{id:string,name:string,description:?string,status:string,category_id:string,variants:list<array{id:string,name:string,description:?string,status:?string}>}>
     * }>
     */
    public function present(ComponentLibraryCatalog $catalog): array
    {
        $libraries = [];

        foreach ($catalog->all() as $registration) {
            if (!$registration instanceof ComponentLibraryRegistration) {
                continue;
            }

            $descriptor = $registration->descriptor;
            $packageId = $registration->packageId->value();
            $variantsByBlock = [];

            foreach ($descriptor->variants as $variant) {
                $variantsByBlock[$variant->blockId->value][] = [
                    'id' => $variant->id->value,
                    'name' => $variant->name,
                    'description' => $variant->description,
                    'status' => $variant->status?->value,
                ];
            }

            $blocks = [];
            foreach ($descriptor->blocks as $block) {
                $blocks[] = [
                    'id' => $block->id->value,
                    'name' => $block->name,
                    'description' => $block->description,
                    'status' => $block->status->value,
                    'category_id' => $block->categoryId->value,
                    'variants' => $variantsByBlock[$block->id->value] ?? [],
                ];
            }

            $categories = [];
            foreach ($descriptor->categories as $category) {
                $categories[] = [
                    'id' => $category->id->value,
                    'name' => $category->name,
                    'description' => $category->description,
                ];
            }

            $libraries[] = [
                'key' => $packageId . '/' . $descriptor->id->value,
                'package_id' => $packageId,
                'id' => $descriptor->id->value,
                'name' => $descriptor->name,
                'description' => $descriptor->description,
                'status' => $descriptor->status->value,
                'categories' => $categories,
                'blocks' => $blocks,
            ];
        }

        usort($libraries, static fn (array $a, array $b): int => [$a['name'], $a['key']] <=> [$b['name'], $b['key']]);

        return $libraries;
    }
}
