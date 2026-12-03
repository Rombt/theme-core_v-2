<?php
declare(strict_types=1);

namespace Tests\Unit\ThemeConfiguration\Domains\StaticResources;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources\StaticResourcesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\StaticResources\StaticResourcesValidator;

final class StaticResourcesValidatorTest extends TestCase
{
    public function testAcceptsValidResourcesAndArbitraryFileExtensions(): void
    {
        $configuration = new StaticResourcesConfiguration([
            'helpers' => [
                'resource' => 'static/helpers',
                'files' => [
                    ['source' => 'helpers.php', 'destination' => 'inc/helpers.php'],
                    ['source' => 'license.txt', 'destination' => 'licenses/helpers.txt'],
                ],
            ],
        ]);

        (new StaticResourcesValidator())->validate(
            new ConfigurationDomain(new DomainId('static_resources'), $configuration),
        );

        self::assertCount(1, $configuration->resources());
    }

    public function testRejectsSourcePathTraversal(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid source path');

        $configuration = new StaticResourcesConfiguration([
            'helpers' => [
                'resource' => 'static/helpers',
                'files' => [
                    ['source' => '../helpers.php', 'destination' => 'inc/helpers.php'],
                ],
            ],
        ]);

        (new StaticResourcesValidator())->validate(
            new ConfigurationDomain(new DomainId('static_resources'), $configuration),
        );
    }

    public function testRejectsDuplicateDestinationsCaseInsensitively(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Duplicate static resource destination');

        $configuration = new StaticResourcesConfiguration([
            'one' => [
                'resource' => 'static/one',
                'files' => [['source' => 'a.php', 'destination' => 'inc/helpers.php']],
            ],
            'two' => [
                'resource' => 'static/two',
                'files' => [['source' => 'b.php', 'destination' => 'INC/HELPERS.PHP']],
            ],
        ]);

        (new StaticResourcesValidator())->validate(
            new ConfigurationDomain(new DomainId('static_resources'), $configuration),
        );
    }
}
