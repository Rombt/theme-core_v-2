<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningDefinitionsConfiguration;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningDefinitionsValidator;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;

final class ProvisioningDefinitionsConfigurationTest extends TestCase
{
    public function testExposesExplicitFrontPageReference(): void
    {
        $configuration = ProvisioningDefinitionsConfiguration::fromArray([
            'front_page' => 'home',
            'pages' => [
                'home' => [
                    'content_object' => 'home',
                    'slug' => 'home',
                    'status' => 'published',
                ],
            ],
        ]);

        (new ProvisioningDefinitionsValidator())->validate(
            new ConfigurationDomain(new DomainId('provisioning-definitions'), $configuration),
        );

        self::assertSame('home', $configuration->frontPage());
    }

    public function testRejectsFrontPageWithoutProvisioningPageDeclaration(): void
    {
        $configuration = ProvisioningDefinitionsConfiguration::fromArray([
            'front_page' => 'missing',
            'pages' => [
                'home' => [
                    'content_object' => 'home',
                    'slug' => 'home',
                    'status' => 'published',
                ],
            ],
        ]);

        $this->expectException(\InvalidArgumentException::class);
        (new ProvisioningDefinitionsValidator())->validate(
            new ConfigurationDomain(new DomainId('provisioning-definitions'), $configuration),
        );
    }

    public function testFrontPageRemainsOptionalForExistingPackages(): void
    {
        $configuration = ProvisioningDefinitionsConfiguration::fromArray([
            'pages' => [
                'about' => [
                    'content_object' => 'about',
                    'slug' => 'about',
                    'status' => 'draft',
                ],
            ],
        ]);

        self::assertNull($configuration->frontPage());
    }
}
