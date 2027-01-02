<?php

declare(strict_types=1);

namespace Tests\Unit\ComponentLibrary;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ComponentLibrary\PortableBlockDescriptor;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Compositions\CompositionsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesConfiguration;

final class PortableBlockDescriptorTest extends TestCase
{
    /** @return array<string, mixed> */
    private function validDescriptor(): array
    {
        return [
            'contract_version' => '1.0',
            'id' => 'header-classic',
            'root' => ['type' => 'composition', 'id' => 'header'],
            'resource_map' => [
                'headers/classic' => 'resources/headers/classic',
                'interface/site-logo' => 'resources/interface/site-logo',
            ],
            'nodes' => [
                'site-logo' => [
                    'type' => 'template-part',
                    'resource' => 'interface/site-logo',
                    'name' => 'Site logo',
                ],
            ],
            'compositions' => [
                'header' => [
                    'type' => 'header',
                    'resource' => 'headers/classic',
                    'children' => [
                        ['id' => 'logo', 'node' => 'site-logo', 'slot' => 1],
                        ['id' => 'navigation', 'node' => 'primary-navigation', 'slot' => 2],
                        ['id' => 'shared', 'composition' => 'shared-utility-bar'],
                    ],
                ],
            ],
            'dependencies' => [
                'blocks' => ['utility-bar'],
                'nodes' => ['primary-navigation'],
                'compositions' => ['shared-utility-bar'],
            ],
        ];
    }

    public function testCreatesPortableDescriptorUsingExistingDomainModels(): void
    {
        $descriptor = PortableBlockDescriptor::fromArray($this->validDescriptor());

        self::assertSame('header-classic', $descriptor->id->value);
        self::assertSame('composition', $descriptor->rootType);
        self::assertSame('header', $descriptor->rootId->value);
        self::assertInstanceOf(NodesConfiguration::class, $descriptor->nodes);
        self::assertInstanceOf(CompositionsConfiguration::class, $descriptor->compositions);
        self::assertSame('resources/headers/classic', $descriptor->resourceMap['headers/classic']);
        self::assertSame('primary-navigation', $descriptor->dependencies->nodes[0]->value);
        self::assertSame('shared-utility-bar', $descriptor->dependencies->compositions[0]->value);
    }

    public function testAcceptsNodeAsBlockRoot(): void
    {
        $data = $this->validDescriptor();
        $data['root'] = ['type' => 'node', 'id' => 'site-logo'];
        $data['compositions'] = [];

        $descriptor = PortableBlockDescriptor::fromArray($data);

        self::assertSame('node', $descriptor->rootType);
        self::assertSame('site-logo', $descriptor->rootId->value);
    }

    public function testRejectsUnsupportedContractVersion(): void
    {
        $data = $this->validDescriptor();
        $data['contract_version'] = '2.0';

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }

    public function testRejectsRootThatIsNotDefinedInternally(): void
    {
        $data = $this->validDescriptor();
        $data['root']['id'] = 'missing';

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }

    public function testRejectsUndeclaredExternalNodeDependency(): void
    {
        $data = $this->validDescriptor();
        $data['dependencies']['nodes'] = [];

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }

    public function testRejectsUndeclaredExternalCompositionDependency(): void
    {
        $data = $this->validDescriptor();
        $data['dependencies']['compositions'] = [];

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }

    public function testAcceptsExplicitExternalResourceDependency(): void
    {
        $data = $this->validDescriptor();
        $data['compositions']['header']['resource'] = 'shared/utility-bar';
        $data['dependencies']['resources'] = ['shared/utility-bar'];

        $descriptor = PortableBlockDescriptor::fromArray($data);

        self::assertSame('shared/utility-bar', $descriptor->dependencies->resources[0]->value);
    }

    public function testRejectsUndeclaredResourceReference(): void
    {
        $data = $this->validDescriptor();
        $data['nodes']['site-logo']['resource'] = 'missing/resource';

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }

    public function testRejectsUnsafeResourceSourcePath(): void
    {
        $data = $this->validDescriptor();
        $data['resources']['headers/classic'] = '../outside';

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }

    public function testRejectsSelfDependency(): void
    {
        $data = $this->validDescriptor();
        $data['dependencies']['blocks'][] = 'header-classic';

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }

    public function testRejectsCircularInternalCompositions(): void
    {
        $data = $this->validDescriptor();
        $data['compositions']['header']['children'][] = [
            'id' => 'recursive',
            'composition' => 'header',
        ];

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }

    public function testRejectsUnknownContractFields(): void
    {
        $data = $this->validDescriptor();
        $data['unexpected'] = true;

        $this->expectException(InvalidArgumentException::class);
        PortableBlockDescriptor::fromArray($data);
    }
}
