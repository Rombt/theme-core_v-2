<?php

declare(strict_types=1);

namespace Tests\Integration\Artifacts;

use PHPUnit\Framework\TestCase;

final class CompositionResourceSlotContractTest extends TestCase
{
    public function testEveryCompositionChildSlotHasExactlyOneResourceMarker(): void
    {
        $themeRoot = dirname(__DIR__, 3) . '/config/themes/tc2-test';
        $compositions = require $themeRoot . '/compositions.php';

        foreach ($compositions as $compositionId => $composition) {
            $children = $composition['children'] ?? [];

            if ($children === []) {
                continue;
            }

            $resourceId = $composition['resource'] ?? null;
            self::assertIsString(
                $resourceId,
                sprintf('Composition "%s" must declare a Resource when it has children.', $compositionId),
            );

            $resourcePath = sprintf(
                '%s/resources/components/%s/classic.php',
                $themeRoot,
                $resourceId,
            );
            self::assertFileExists($resourcePath);

            $resourceContent = file_get_contents($resourcePath);
            self::assertNotFalse($resourceContent);

            preg_match_all('/@slot_(\d+)(?!\d)/', $resourceContent, $matches);
            $markerCounts = [];

            foreach ($matches[1] as $slot) {
                $slot = (int) $slot;
                $markerCounts[$slot] = ($markerCounts[$slot] ?? 0) + 1;
            }

            foreach ($children as $child) {
                $slot = $child['slot'] ?? null;
                self::assertIsInt(
                    $slot,
                    sprintf(
                        'Child "%s" in Composition "%s" must declare a slot.',
                        $child['id'] ?? '(unknown)',
                        $compositionId,
                    ),
                );

                self::assertSame(
                    1,
                    $markerCounts[$slot] ?? 0,
                    sprintf(
                        'Composition "%s" assigns child "%s" to slot %d, but its Resource must declare exactly one @slot_%d marker.',
                        $compositionId,
                        $child['id'] ?? '(unknown)',
                        $slot,
                        $slot,
                    ),
                );
            }
        }
    }
}
