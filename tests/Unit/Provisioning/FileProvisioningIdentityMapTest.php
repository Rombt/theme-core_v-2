<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Provisioning\Execution\Infrastructure\FileProvisioningIdentityMap;

final class FileProvisioningIdentityMapTest extends TestCase
{
    private string $directory;
    private string $filePath;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'theme-core-provisioning-' . bin2hex(random_bytes(8));
        $this->filePath = $this->directory . DIRECTORY_SEPARATOR . 'identity-map.json';
    }

    protected function tearDown(): void
    {
        foreach ([$this->filePath, $this->filePath . '.lock'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testStoresAndRetrievesNativeIdentifiersByPlatformPackageAndPage(): void
    {
        $map = new FileProvisioningIdentityMap($this->filePath);

        self::assertNull($map->find('wordpress', 'site-state', 'home'));

        $map->store('wordpress', 'site-state', 'home', '42');

        self::assertSame('42', $map->find('wordpress', 'site-state', 'home'));
        self::assertNull($map->find('shopify', 'site-state', 'home'));
        self::assertNull($map->find('wordpress', 'another-state', 'home'));
        self::assertNull($map->find('wordpress', 'site-state', 'about'));
    }

    public function testMappingSurvivesCreationOfANewMapInstance(): void
    {
        (new FileProvisioningIdentityMap($this->filePath))
            ->store('wordpress', 'site-state', 'home', '42');

        $reopened = new FileProvisioningIdentityMap($this->filePath);

        self::assertSame('42', $reopened->find('wordpress', 'site-state', 'home'));
    }

    public function testRejectsEmptyNativeIdentifier(): void
    {
        $map = new FileProvisioningIdentityMap($this->filePath);

        $this->expectException(\InvalidArgumentException::class);
        $map->store('wordpress', 'site-state', 'home', '');
    }
}
