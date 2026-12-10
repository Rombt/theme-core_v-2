<?php

declare(strict_types=1);

namespace Tests\Unit\Runtime\Stages;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\Artifact;
use Rombt\ThemeCore\Artifacts\ArtifactCollection;
use Rombt\ThemeCore\Artifacts\ArtifactId;
use Rombt\ThemeCore\Artifacts\ArtifactType;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\Configuration\Contracts\ConfigurationInterface;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Session\BuildResources;
use Rombt\ThemeCore\Runtime\Session\BuildSession;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\Runtime\Stages\WriteThemeArtifactsStage;
use Rombt\ThemeCore\ThemeConfiguration\DiscoveredPackage;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;

final class WriteThemeArtifactsStageTest extends TestCase
{
    private string $outputPath;

    protected function setUp(): void
    {
        $this->outputPath = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'theme-core-output-'
            . bin2hex(random_bytes(6));

        mkdir($this->outputPath, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->outputPath);
    }

    public function testWritesClassicThemeDirectlyIntoOutputRoot(): void
    {
        $this->assertWritesSelectedArchitecture('classic');
    }

    public function testWritesBlockThemeDirectlyIntoOutputRoot(): void
    {
        $this->assertWritesSelectedArchitecture('block');
    }

    private function assertWritesSelectedArchitecture(string $architecture): void
    {
        $otherArchitecture = $architecture === 'classic' ? 'block' : 'classic';
        $artifacts = new ArtifactCollection();

        $artifacts->add($this->artifact(
            'style:css',
            'style.css',
            "/*\nTheme Name: Lusoria " . ucfirst($architecture) . "\n*/\n",
            'shared',
        ));

        $artifacts->add($this->artifact(
            'functions:selected',
            'functions.php',
            '<?php // selected',
            $architecture,
        ));

        $artifacts->add($this->artifact(
            'functions:other',
            'other.php',
            '<?php // other',
            $otherArchitecture,
        ));

        $package = new ThemeConfigurationPackage(
            new DiscoveredPackage(
                new PackageId('lusoria'),
                [
                    'name' => 'Lusoria',
                    'build' => ['architectures' => [$architecture]],
                ],
                '/packages/lusoria',
            ),
            new DomainCollection(),
        );

        $session = new BuildSession(
            'test-session',
            $package,
            new BuildResources(),
            $artifacts,
        );

        $configuration = new class($this->outputPath) implements ConfigurationInterface {
            public function __construct(private readonly string $outputPath)
            {
            }

            public function get(string $key): mixed
            {
                return $key === 'paths.output' ? $this->outputPath : null;
            }

            public function all(): array
            {
                return ['paths' => ['output' => $this->outputPath]];
            }
        };

        $application = new Application();
        $application->setContext(new ApplicationContext([
            ApplicationContextKeys::LOGGER => new \stdClass(),
        ]));

        $context = new ExecutionContext(
            $session,
            $this->createStub(CompositionRuntimeInterface::class),
        );

        $result = (new WriteThemeArtifactsStage($configuration))->execute(
            $context,
            $application,
        );

        self::assertTrue($result->isSuccess(), $result->getError()?->getMessage() ?? 'Theme artifact writing stage failed.');

        $themePath = $this->outputPath
            . DIRECTORY_SEPARATOR
            . 'lusoria-'
            . $architecture;

        self::assertSame(
            [$themePath],
            $session->getResource(SessionKeys::THEME_BUILD_PATHS),
        );
        self::assertFileExists($themePath . DIRECTORY_SEPARATOR . 'style.css');
        self::assertFileExists($themePath . DIRECTORY_SEPARATOR . 'functions.php');
        self::assertFileDoesNotExist($themePath . DIRECTORY_SEPARATOR . 'other.php');
        self::assertDirectoryDoesNotExist($this->outputPath . DIRECTORY_SEPARATOR . 'classic');
        self::assertDirectoryDoesNotExist($this->outputPath . DIRECTORY_SEPARATOR . 'block');
    }

    private function artifact(
        string $id,
        string $destination,
        string $content,
        string $architecture,
    ): Artifact {
        return new Artifact(
            new ArtifactId($id),
            ArtifactType::FILE,
            $destination,
            $content,
            ['architecture' => $architecture],
        );
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $entryPath = $path . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($entryPath)) {
                $this->removeDirectory($entryPath);
                continue;
            }

            unlink($entryPath);
        }

        rmdir($path);
    }
}
