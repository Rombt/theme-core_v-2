<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeComponents;

use LogicException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeComponents\Contracts\ThemeComponentBuilderInterface;
use Rombt\ThemeCore\ThemeComponents\ThemeComponent;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentBuilderRegistry;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ConfigurationDomainInterface;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemeComponentDomainInterface;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;

final class ThemeComponentBuilderRegistryTest extends TestCase
{
    public function testNonComponentConfigurationDomainsAreExcludedFromComponentBuilding(): void
    {
        $componentDomain = new ConfigurationDomain(
            new DomainId('nodes'),
            new class implements ThemeComponentDomainInterface {},
        );
        $contentDomain = new ConfigurationDomain(
            new DomainId('page-composition-assignments'),
            new class implements ConfigurationDomainInterface {},
        );

        $builder = $this->createBuilder('nodes');
        $registry = new ThemeComponentBuilderRegistry([$builder]);
        $package = $this->createPackage([$componentDomain, $contentDomain]);

        $entries = iterator_to_array($registry->buildersFor($package));

        self::assertCount(1, $entries);
        self::assertSame($componentDomain, $entries[0]['domain']);
        self::assertSame($builder, $entries[0]['builder']);
    }

    public function testMarkedComponentDomainWithoutBuilderStillFails(): void
    {
        $domain = new ConfigurationDomain(
            new DomainId('nodes'),
            new class implements ThemeComponentDomainInterface {},
        );
        $registry = new ThemeComponentBuilderRegistry([]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No ThemeComponentBuilder registered for domain "nodes".');

        iterator_to_array($registry->buildersFor($this->createPackage([$domain])));
    }

    /**
     * @param list<ConfigurationDomain> $domains
     */
    private function createPackage(array $domains): ThemeConfigurationPackage
    {
        $package = new class implements ThemePackageInterface {
            public function id(): PackageId
            {
                return new PackageId('test');
            }

            public function path(): string
            {
                return '/test';
            }

            public function configuration(): array
            {
                return [];
            }
        };

        return new ThemeConfigurationPackage($package, new DomainCollection($domains));
    }

    private function createBuilder(string $domainId): ThemeComponentBuilderInterface
    {
        return new class($domainId) implements ThemeComponentBuilderInterface {
            public function __construct(private readonly string $domainId)
            {
            }

            public function supports(ConfigurationDomain $domain): bool
            {
                return $domain->id()->value() === $this->domainId;
            }

            public function build(ConfigurationDomain $domain): ThemeComponent
            {
                throw new LogicException('Build is not required by this registry test.');
            }
        };
    }
}
