<?php

declare(strict_types=1);

namespace Tests\\Unit\\Composition\\Resolution;

use PHPUnit\\Framework\\TestCase;
use Rombt\\ThemeCore\\Composition\\Contracts\\DependencyResolverInterface;
use Rombt\\ThemeCore\\Composition\\Contracts\\LifecycleManagerInterface;
use Rombt\\ThemeCore\\Composition\\Contracts\\ServiceFactoryInterface;
use Rombt\\ThemeCore\\Composition\\Contracts\\ServiceRegistryInterface;
use Rombt\\ThemeCore\\Composition\\Resolution\\ResolutionContext;
use Rombt\\ThemeCore\\Composition\\Resolution\\ServiceComposer;
use RuntimeException;

final class ServiceComposerRegistrationTest extends TestCase
{
    public function testRegistersAndResolvesAnExistingServiceInstance(): void
    {
        $composer = $this->composer();
        $instance = new \\stdClass();

        $composer->registerInstance('test.service', $instance);

        self::assertSame($instance, $composer->get('test.service'));
    }

    public function testRejectsRegisteringTheSameServiceInstanceTwice(): void
    {
        $composer = $this->composer();
        $composer->registerInstance('test.service', new \\stdClass());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Service instance "test.service" is already registered.');

        $composer->registerInstance('test.service', new \\stdClass());
    }

    private function composer(): ServiceComposer
    {
        return new ServiceComposer(
            $this->createStub(ServiceRegistryInterface::class),
            $this->createStub(DependencyResolverInterface::class),
            $this->createStub(ServiceFactoryInterface::class),
            $this->createStub(LifecycleManagerInterface::class),
            new ResolutionContext(),
        );
    }
}
