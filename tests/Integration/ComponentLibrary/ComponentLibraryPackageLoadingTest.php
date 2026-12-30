<?php

declare(strict_types=1);

namespace Tests\Integration\ComponentLibrary;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryCatalogFactory;
use Rombt\ThemeCore\ThemeConfiguration\Contracts\ThemePackageInterface;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistration;
use Rombt\ThemeCore\ThemeConfiguration\DomainRegistry;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\PackageLoader;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesValidator;

final class ComponentLibraryPackageLoadingTest extends TestCase
{
    private string $root;

    /** @var list<string> Directory symlinks/junctions created by this test. */
    private array $directoryLinks = [];

    private ?string $directoryLinkFailure = null;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/tc-library-integration-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->directoryLinks) as $link) {
            $this->removeDirectoryLink($link);
        }

        $this->removeDirectory($this->root);
        $this->removeDirectory($this->root . '-outside-library-resource');
        $this->removeDirectory($this->root . '-outside-descriptor');
        $this->removeDirectory($this->root . '-outside-resource');
    }

    public function testPackageWithoutLibrariesLoadsSuccessfully(): void
    {
        $loaded = $this->loadPackage('plain-package', []);
        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertSame([], $loaded->componentLibraryDiagnostics());
    }

    public function testRegistersOneLibraryThroughPackageLoader(): void
    {
        $loaded = $this->loadPackage('single-package', [$this->library('general')]);
        self::assertCount(1, $loaded->componentLibraries()->all());
        self::assertSame('single-package/general', $loaded->componentLibraries()->all()[0]->identity());
    }

    public function testRegistersMultipleLibrariesFromOnePackage(): void
    {
        $loaded = $this->loadPackage('multi-package', [
            $this->library('general'),
            $this->library('marketing'),
        ]);
        self::assertCount(2, $loaded->componentLibraries()->all());
        self::assertSame([], $loaded->componentLibraryDiagnostics());
    }

    public function testAggregatesLibrariesFromMultiplePackagesIntoOneCatalog(): void
    {
        $first = $this->loadPackage('package-one', [$this->library('general')]);
        $second = $this->loadPackage('package-two', [$this->library('general')]);
        $catalog = (new ComponentLibraryCatalogFactory())->create([$first, $second]);

        self::assertCount(2, $catalog->all());
        self::assertNotNull($catalog->find('package-one', 'general'));
        self::assertNotNull($catalog->find('package-two', 'general'));
    }

    public function testRejectsBothDeclarationsWhenLibraryIdIsRepeatedInPackage(): void
    {
        $declaration = $this->library('general');
        $loaded = $this->loadPackage('duplicate-package', [$declaration, $declaration]);
        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertCount(2, $loaded->componentLibraryDiagnostics());
    }

    public function testInvalidDescriptorDoesNotPreventOtherLibrariesFromLoading(): void
    {
        $loaded = $this->loadPackage('isolated-errors', [
            $this->library('broken', ['contract_version' => 'unsupported']),
            $this->library('valid'),
        ]);
        self::assertCount(1, $loaded->componentLibraries()->all());
        self::assertSame('valid', $loaded->componentLibraries()->all()[0]->descriptor->id->value);
        self::assertCount(1, $loaded->componentLibraryDiagnostics());
    }

    public function testRegistersDemoOnlyBlockWithoutNodeOrComposition(): void
    {
        $loaded = $this->loadPackage('demo-only-block', [
            $this->library('demo', $this->descriptorWithBlock('demo', [])),
        ]);

        self::assertCount(1, $loaded->componentLibraries()->all());
        self::assertSame([], $loaded->componentLibraryDiagnostics());
        $block = $loaded->componentLibraries()->all()[0]->descriptor->blocks[0];
        self::assertNull($block->node);
        self::assertNull($block->composition);
    }

    public function testReportsUnknownNodeReference(): void
    {
        $loaded = $this->loadPackage('unknown-node', [
            $this->library('node-library', $this->descriptorWithBlock('node-library', ['node' => 'missing-node'])),
        ]);
        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertStringContainsString('unknown Node "missing-node"', $loaded->componentLibraryDiagnostics()[0]->message);
    }

    public function testReportsUnknownCompositionReference(): void
    {
        $loaded = $this->loadPackage('unknown-composition', [
            $this->library('composition-library', $this->descriptorWithBlock(
                'composition-library',
                ['composition' => 'missing-composition'],
            )),
        ]);
        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertStringContainsString('unknown Composition "missing-composition"', $loaded->componentLibraryDiagnostics()[0]->message);
    }

    public function testReportsMissingComponentResource(): void
    {
        $loaded = $this->loadPackage(
            'missing-resource',
            [$this->library('resource-library', $this->descriptorWithBlock('resource-library', ['node' => 'hero']))],
            withNode: true,
        );
        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertStringContainsString(
            'Referenced Component Resource "missing-resource"',
            $loaded->componentLibraryDiagnostics()[0]->message,
        );
    }

    public function testResolvesBlockResourcesRelativeToLibraryRoot(): void
    {
        $loaded = $this->loadPackage(
            'library-local-resource',
            [$this->library(
                'local',
                $this->descriptorWithBlock('local', ['node' => 'hero', 'resources' => ['blocks/hero']]),
            ) + ['resource_files' => ['blocks/hero/view.php']]],
            withNode: true,
            nodeResource: null,
        );

        self::assertCount(1, $loaded->componentLibraries()->all());
        self::assertSame([], $loaded->componentLibraryDiagnostics());
    }

    public function testThemeResourcePackageDoesNotSatisfyBlockLibraryResource(): void
    {
        $packageRoot = $this->packageRoot('separated-resources');
        mkdir($packageRoot . '/resources/components/blocks/hero', 0777, true);
        $loaded = $this->loadPackageAt(
            $packageRoot,
            'separated-resources',
            [$this->library(
                'local',
                $this->descriptorWithBlock('local', ['node' => 'hero', 'resources' => ['blocks/hero']]),
            )],
            withNode: true,
            nodeResource: null,
        );

        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertStringContainsString(
            'Referenced Component Library Resource "blocks/hero" does not exist in this library',
            $loaded->componentLibraryDiagnostics()[0]->message,
        );
    }

    public function testRejectsUnsafeLibraryResourceReference(): void
    {
        $loaded = $this->loadPackage(
            'unsafe-library-resource',
            [$this->library(
                'unsafe',
                $this->descriptorWithBlock('unsafe', ['node' => 'hero', 'resources' => ['../outside']]),
            )],
            withNode: true,
            nodeResource: null,
        );

        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertStringContainsString('Invalid resource reference', $loaded->componentLibraryDiagnostics()[0]->message);
    }

    public function testRejectsLibraryResourceSymlinkThatResolvesOutsideLibrary(): void
    {
        $outside = $this->root . '-outside-library-resource';
        mkdir($outside, 0777, true);
        file_put_contents($outside . '/view.php', 'outside');
        $loaded = $this->loadPackage(
            'library-resource-symlink',
            [$this->library(
                'linked',
                $this->descriptorWithBlock('linked', ['node' => 'hero', 'resources' => ['blocks/hero']]),
            ) + ['resource_symlinks' => ['blocks/hero' => $outside]]],
            withNode: true,
            nodeResource: null,
        );

        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertStringContainsString(
            'Component Library Resource "blocks/hero" resolves outside the library root',
            $loaded->componentLibraryDiagnostics()[0]->message,
        );
    }

    public function testRejectsDescriptorSymlinkThatResolvesOutsidePackage(): void
    {
        $outside = $this->root . '-outside-descriptor';
        mkdir($outside, 0777, true);
        file_put_contents($outside . '/escaped.php', '<?php return ' . var_export($this->descriptor('escaped'), true) . ';');
        $packageRoot = $this->packageRoot('descriptor-symlink');
        $link = $packageRoot . '/config/libraries';
        mkdir(dirname($link), 0777, true);

        if (!$this->createDirectoryLink($outside, $link)) {
            self::markTestSkipped($this->directoryLinkUnavailableMessage($link));
        }

        $loaded = $this->loadPackageAt($packageRoot, 'descriptor-symlink', [
            ['id' => 'escaped', 'path' => 'config/libraries/escaped.php'],
        ]);
        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertStringContainsString(
            'resolves outside the package root',
            $loaded->componentLibraryDiagnostics()[0]->message,
        );
    }

    public function testRejectsThemeComponentResourceSymlinkThatResolvesOutsidePackage(): void
    {
        $packageRoot = $this->packageRoot('resource-symlink');
        $outside = $this->root . '-outside-resource';
        mkdir($outside, 0777, true);
        mkdir($packageRoot . '/resources/components', 0777, true);

        if (!$this->createDirectoryLink($outside, $packageRoot . '/resources/components/hero')) {
            self::markTestSkipped($this->directoryLinkUnavailableMessage($packageRoot . '/resources/components/hero'));
        }

        $loaded = $this->loadPackageAt(
            $packageRoot,
            'resource-symlink',
            [$this->library('resource-library', $this->descriptorWithBlock('resource-library', ['node' => 'hero']))],
            withNode: true,
            nodeResource: 'hero',
        );
        self::assertSame([], $loaded->componentLibraries()->all());
        self::assertStringContainsString(
            'Referenced Component Resource "hero"',
            $loaded->componentLibraryDiagnostics()[0]->message,
        );
    }

    private function loadPackage(
        string $id,
        array $libraries,
        bool $withNode = false,
        ?string $nodeResource = 'missing-resource',
    ): ThemeConfigurationPackage {
        return $this->loadPackageAt(
            $this->packageRoot($id),
            $id,
            $libraries,
            $withNode,
            $nodeResource,
        );
    }

    private function loadPackageAt(
        string $root,
        string $id,
        array $libraries,
        bool $withNode = false,
        ?string $nodeResource = 'missing-resource',
    ): ThemeConfigurationPackage {
        $declarations = [];
        foreach ($libraries as $index => $library) {
            $path = $library['path'] ?? ('libraries/' . $library['id'] . '/library.php');

            if (array_key_exists('descriptor', $library)) {
                $file = $root . '/' . $path;
                $directory = dirname($file);

                if (!is_dir($directory)) {
                    mkdir($directory, 0777, true);
                }

                file_put_contents($file, '<?php return ' . var_export($library['descriptor'], true) . ';');
            }

            $libraryRoot = dirname($root . '/' . $path);
            foreach ($library['resource_files'] ?? [] as $resourceFile) {
                $resourcePath = $libraryRoot . '/' . $resourceFile;
                if (!is_dir(dirname($resourcePath))) {
                    mkdir(dirname($resourcePath), 0777, true);
                }
                file_put_contents($resourcePath, 'library resource');
            }
            foreach ($library['resource_symlinks'] ?? [] as $resourceLink => $target) {
                $linkPath = $libraryRoot . '/' . $resourceLink;
                if (!is_dir(dirname($linkPath))) {
                    mkdir(dirname($linkPath), 0777, true);
                }
                if (!$this->createDirectoryLink($target, $linkPath)) {
                    self::markTestSkipped($this->directoryLinkUnavailableMessage($linkPath));
                }
            }

            $declarations[] = ['id' => $library['id'], 'path' => $path];
        }

        if ($withNode) {
            if (!is_dir($root . '/config')) {
                mkdir($root . '/config', 0777, true);
            }
            $nodeDefinition = $nodeResource === null
                ? "['type' => 'template']"
                : "['type' => 'template', 'resource' => '" . $nodeResource . "']";
            file_put_contents(
                $root . '/config/nodes.php',
                "<?php return ['hero' => " . $nodeDefinition . "];",
            );
        }

        $package = new class($root, $id, $declarations, $withNode) implements ThemePackageInterface {
            public function __construct(
                private string $root,
                private string $packageId,
                private array $libraries,
                private bool $withNode,
            ) {
            }
            public function id(): PackageId { return new PackageId($this->packageId); }
            public function path(): string { return $this->root; }
            public function configuration(): array
            {
                return [
                    'build' => ['architectures' => ['classic']],
                    'domains' => $this->withNode ? ['nodes' => 'config/nodes.php'] : [],
                    'theme' => ['resource_package' => 'resources'],
                    'component_libraries' => $this->libraries,
                ];
            }
        };

        $domains = $withNode
            ? new DomainRegistry([
                'nodes' => new DomainRegistration(
                    new DomainId('nodes'),
                    NodesConfiguration::class,
                    new NodesValidator(),
                ),
            ])
            : new DomainRegistry();

        return (new PackageLoader($domains))->load($package);
    }

    private function packageRoot(string $id): string
    {
        $path = $this->root . '/' . $id;
        mkdir($path, 0777, true);
        return $path;
    }

    private function library(string $id, ?array $descriptor = null): array
    {
        return ['id' => $id, 'descriptor' => $descriptor ?? $this->descriptor($id)];
    }

    private function descriptor(string $id): array
    {
        return ['contract_version' => '2.0', 'id' => $id, 'name' => ucfirst($id), 'status' => 'ready'];
    }

    private function descriptorWithBlock(string $id, array $reference): array
    {
        return [
            'contract_version' => '2.0',
            'id' => $id,
            'name' => ucfirst($id),
            'status' => 'ready',
            'categories' => [['id' => 'content', 'name' => 'Content']],
            'blocks' => [[
                'id' => 'hero',
                'name' => 'Hero',
                'status' => 'ready',
                'category_id' => 'content',
            ] + $reference],
        ];
    }

    /**
     * Create a directory link that realpath() resolves to its target.
     *
     * Windows directory junctions provide the required path-redirection
     * semantics without requiring the symbolic-link privilege.
     */
    private function createDirectoryLink(string $target, string $link): bool
    {
        $this->directoryLinkFailure = null;
        clearstatcache(true, $target);
        clearstatcache(true, $link);

        if (!is_dir($target)) {
            $this->directoryLinkFailure = sprintf('Link target is not an existing directory: "%s".', $target);
            return false;
        }

        if (@symlink($target, $link)) {
            $this->directoryLinks[] = $link;
            return true;
        }

        if (DIRECTORY_SEPARATOR !== '\\' || !class_exists(Process::class)) {
            $this->directoryLinkFailure = 'Directory symlink creation failed and Windows Junction fallback is unavailable.';
            return false;
        }

        // mklink is a cmd.exe built-in. Symfony's argv escaping changes
        // the nested quoting expected by cmd.exe /c, so use its shell-command
        // mode and normalize PHP's mixed-separator temporary paths first.
        $linkPath = str_replace('/', '\\', $link);
        $targetPath = str_replace('/', '\\', $target);
        $command = sprintf(
            'cmd.exe /d /c mklink /J "%s" "%s"',
            $linkPath,
            $targetPath,
        );

        try {
            $process = Process::fromShellCommandline($command);
            $process->run();
            clearstatcache(true, $link);

            $resolvedLink = realpath($link);
            $resolvedTarget = realpath($target);
            $linkExists = is_dir($link) && $resolvedLink !== false;

            // Track a created junction before validation so tearDown() can
            // always remove it, including when path validation fails.
            if ($linkExists) {
                $this->directoryLinks[] = $link;
            }

            if (
                $process->isSuccessful()
                && $linkExists
                && $resolvedTarget !== false
                && $this->pathsEqual($resolvedLink, $resolvedTarget)
            ) {
                return true;
            }

            $this->directoryLinkFailure = sprintf(
                "Junction command failed validation (exit code: %s). stdout: %s stderr: %s",
                (string) $process->getExitCode(),
                trim($process->getOutput()) ?: '(empty)',
                trim($process->getErrorOutput()) ?: '(empty)',
            );
            if ($linkExists && $resolvedTarget !== false && !$this->pathsEqual($resolvedLink, $resolvedTarget)) {
                $this->directoryLinkFailure .= sprintf(
                    ' Resolved link "%s" does not match target "%s".',
                    $resolvedLink,
                    $resolvedTarget,
                );
            }
        } catch (\Throwable $exception) {
            $this->directoryLinkFailure = sprintf(
                'Unable to execute Junction command: %s: %s',
                $exception::class,
                $exception->getMessage(),
            );
        }

        return false;
    }

    private function pathsEqual(string $left, string $right): bool
    {
        $normalize = static function (string $path): string {
            $path = str_replace('/', DIRECTORY_SEPARATOR, $path);

            if (DIRECTORY_SEPARATOR === '\\') {
                if (str_starts_with($path, '\\\\?\\UNC\\')) {
                    $path = '\\\\' . substr($path, 8);
                } elseif (str_starts_with($path, '\\\\?\\')) {
                    $path = substr($path, 4);
                }

                return strtolower(rtrim($path, '\\'));
            }

            return rtrim($path, DIRECTORY_SEPARATOR);
        };

        if ($normalize($left) === $normalize($right)) {
            return true;
        }

        // Windows may expose 8.3 and long-name forms for the same directory.
        // Compare filesystem identity when PHP provides usable inode values.
        if (DIRECTORY_SEPARATOR === '\\') {
            $leftStat = @stat($left);
            $rightStat = @stat($right);

            return $leftStat !== false
                && $rightStat !== false
                && (int) $leftStat['ino'] > 0
                && (int) $rightStat['ino'] > 0
                && (int) $leftStat['dev'] === (int) $rightStat['dev']
                && (int) $leftStat['ino'] === (int) $rightStat['ino'];
        }

        return false;
    }

    private function directoryLinkUnavailableMessage(string $link): string
    {
        $message = sprintf(
            'Cannot create a directory symlink or junction for "%s" in this environment.',
            $link,
        );

        return $this->directoryLinkFailure === null
            ? $message
            : $message . ' ' . $this->directoryLinkFailure;
    }

    private function removeDirectoryLink(string $link): void
    {
        clearstatcache(true, $link);

        if (is_link($link)) {
            @unlink($link);
            return;
        }

        // A Windows junction is a directory reparse point but is not always
        // reported by is_link(); remove it with rmdir() without traversing it.
        if (is_dir($link)) {
            @rmdir($link);
        }
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $child = $path . DIRECTORY_SEPARATOR . $item;
            if (in_array($child, $this->directoryLinks, true)) {
                // Never recurse into a link target, even if junction removal failed.
                @rmdir($child);
                continue;
            }
            is_link($child) || !is_dir($child) ? @unlink($child) : $this->removeDirectory($child);
        }
        @rmdir($path);
    }
}
