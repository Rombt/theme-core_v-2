<?php
declare(strict_types=1);
namespace Tests\Unit\ThemeConfiguration;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations\IntegrationsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Integrations\IntegrationsValidator;
final class IntegrationsValidatorTest extends TestCase
{
    public function testAcceptsEmptyIntegrationConfiguration(): void
    {
        (new IntegrationsValidator())->validate(new ConfigurationDomain(new DomainId('integrations'), new IntegrationsConfiguration([])));
        self::assertTrue(true);
    }
    public function testRejectsInvalidEnabledValue(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('field [enabled] must be bool');
        (new IntegrationsValidator())->validate(new ConfigurationDomain(new DomainId('integrations'), new IntegrationsConfiguration([
            'wordpress.assets' => ['enabled' => 'yes'],
        ])));
    }
}
