<?php
declare(strict_types=1);
namespace Tests\Unit\ThemeConfiguration\Domains\ContentCompositionMappings;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistry;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionDomainRegistryFactory;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
final class ContentCompositionDomainRegistryFactoryTest extends TestCase
{
    public function testExtendsExistingDomainRegistry(): void
    {
        $registry=(new ContentCompositionDomainRegistryFactory())->extend(new DomainRegistry());
        self::assertTrue($registry->has(new DomainId('page-composition-assignments')));
        self::assertTrue($registry->has(new DomainId('content-composition-mappings')));
    }
}