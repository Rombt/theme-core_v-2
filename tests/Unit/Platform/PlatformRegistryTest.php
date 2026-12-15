<?php
declare(strict_types=1);
namespace Tests\Unit\Platform;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Platform\PlatformId;
use Rombt\ThemeCore\Platform\PlatformRegistry;
use Rombt\ThemeCore\Platform\TargetPlatform;
use Rombt\ThemeCore\Platform\WordPress\WordPressPlatformProvider;
use RuntimeException;
final class PlatformRegistryTest extends TestCase
{
    public function testResolvesRegisteredPlatformByIdentity(): void
    {
        $provider = (new PlatformRegistry([new WordPressPlatformProvider()]))->resolve(new TargetPlatform(new PlatformId('wordpress')));
        self::assertSame('wordpress', $provider->descriptor()->id()->value());
        self::assertTrue($provider->descriptor()->supports('rendering.classic'));
        self::assertTrue($provider->descriptor()->supports('rendering.block'));
    }
    public function testRejectsUnknownPlatform(): void
    {
        $this->expectException(RuntimeException::class);
        (new PlatformRegistry([new WordPressPlatformProvider()]))->resolve(new TargetPlatform(new PlatformId('unknown')));
    }
    public function testRejectsDuplicatePlatformRegistration(): void
    {
        $provider = new WordPressPlatformProvider();
        $this->expectException(\InvalidArgumentException::class);
        new PlatformRegistry([$provider, $provider]);
    }
}
