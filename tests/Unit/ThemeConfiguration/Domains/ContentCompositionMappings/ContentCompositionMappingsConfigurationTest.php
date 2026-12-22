<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration\Domains\ContentCompositionMappings;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionMappingsConfiguration;

final class ContentCompositionMappingsConfigurationTest extends TestCase
{
    public function testFindReturnsAnExplicitEmptyRuleListForACompositionWithoutNodeInputs(): void
    {
        $configuration = new ContentCompositionMappingsConfiguration([
            'mappings' => [
                'lusoria-content' => [
                    'page' => [
                        'page-full-width' => [],
                    ],
                ],
            ],
        ]);

        self::assertSame(
            [],
            $configuration->find('lusoria-content', 'page', 'page-full-width'),
        );
    }

    public function testFindReturnsNullWhenThePackageTypeCompositionTupleIsNotConfigured(): void
    {
        $configuration = new ContentCompositionMappingsConfiguration([
            'mappings' => [],
        ]);

        self::assertNull(
            $configuration->find('lusoria-content', 'page', 'page-full-width'),
        );
    }
}
