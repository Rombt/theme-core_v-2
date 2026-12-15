<?php
declare(strict_types=1);
namespace Tests\Unit\Integration;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Integration\Contracts\IntegrationInterface;
use Rombt\ThemeCore\Integration\IntegrationRegistry;
use Rombt\ThemeCore\Platform\PlatformId;
use Rombt\ThemeCore\Platform\TargetPlatform;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations\IntegrationsConfiguration;
use RuntimeException;
final class IntegrationRegistryTest extends TestCase
{
    private function integration(): IntegrationInterface
    {
        return new class implements IntegrationInterface {
            public function id(): string { return 'wordpress.assets'; }
            public function supports(TargetPlatform $platform): bool { return $platform->id()->value() === 'wordpress'; }
        };
    }
    public function testResolvesOnlyIntegrationsSupportingSelectedPlatform(): void
    {
        $wordpress = new TargetPlatform(new PlatformId('wordpress'));
        $integration = $this->integration();
        $registry = new IntegrationRegistry([$integration]);
        self::assertSame([$integration], $registry->resolve($wordpress));
        self::assertSame([], $registry->resolve(new TargetPlatform(new PlatformId('other'))));
    }
    public function testResolvesConfiguredIntegrationById(): void
    {
        $integration = $this->integration();
        $registry = new IntegrationRegistry([$integration]);
        $resolved = $registry->resolveConfigured(
            new TargetPlatform(new PlatformId('wordpress')),
            new IntegrationsConfiguration(['wordpress.assets' => ['enabled' => true]]),
        );
        self::assertSame([$integration], $resolved);
    }
    public function testRejectsConfiguredIntegrationThatIsNotRegistered(): void
    {
        $this->expectException(RuntimeException::class);
        (new IntegrationRegistry([]))->resolveConfigured(
            new TargetPlatform(new PlatformId('wordpress')),
            new IntegrationsConfiguration(['missing.integration' => []]),
        );
    }
    public function testDisabledIntegrationDoesNotNeedToBeRegistered(): void
    {
        $resolved = (new IntegrationRegistry([]))->resolveConfigured(
            new TargetPlatform(new PlatformId('wordpress')),
            new IntegrationsConfiguration(['optional.integration' => ['enabled' => false]]),
        );
        self::assertSame([], $resolved);
    }
}
