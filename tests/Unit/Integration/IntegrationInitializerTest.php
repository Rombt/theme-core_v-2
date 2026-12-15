<?php

declare(strict_types=1);

namespace Tests\Unit\Integration;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Integration\Contracts\InitializableIntegrationInterface;
use Rombt\ThemeCore\Integration\IntegrationContext;
use Rombt\ThemeCore\Integration\IntegrationInitializer;
use Rombt\ThemeCore\Platform\PlatformDescriptor;
use Rombt\ThemeCore\Platform\PlatformId;
use Rombt\ThemeCore\Platform\TargetPlatform;
use stdClass;

final class IntegrationInitializerTest extends TestCase
{
    public function testInitializesConfiguredInitializableIntegrations(): void
    {
        $state = new stdClass();
        $state->initialized = false;

        $integration = new class($state) implements InitializableIntegrationInterface {
            public function __construct(private stdClass $state)
            {
            }

            public function id(): string
            {
                return 'test.integration';
            }

            public function supports(TargetPlatform $platform): bool
            {
                return true;
            }

            public function initialize(IntegrationContext $context): void
            {
                $this->state->initialized = $context->target()->id()->value() === 'wordpress';
            }
        };

        $target = new TargetPlatform(new PlatformId('wordpress'));
        $context = new IntegrationContext(
            $target,
            new PlatformDescriptor(new PlatformId('wordpress'), '6.x'),
        );

        (new IntegrationInitializer())->initialize([$integration], $context);

        self::assertTrue($state->initialized);
    }
}
