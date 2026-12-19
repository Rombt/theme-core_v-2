<?php

declare(strict_types=1);

namespace Tests\Unit\Provisioning;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageId;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningDefinitionsConfiguration;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningPackageId;
use Rombt\ThemeCore\Provisioning\Execution\Contracts\ProvisioningIdentityMapInterface;
use Rombt\ThemeCore\Provisioning\Execution\Contracts\ProvisioningPageExecutorInterface;
use Rombt\ThemeCore\Provisioning\Execution\PreparedProvisioning;
use Rombt\ThemeCore\Provisioning\Execution\ProvisioningExecutionService;
use Rombt\ThemeCore\Provisioning\Execution\ProvisioningPageOperation;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use RuntimeException;

final class ProvisioningExecutionServiceTest extends TestCase
{
    private string $root;
    private ProvisioningExecutionService $service;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'provisioning-execution-' . bin2hex(random_bytes(8));
        mkdir($this->root . DIRECTORY_SEPARATOR . 'pages', 0777, true);
        $this->service = new ProvisioningExecutionService();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testExecutesParentBeforeChildAndPassesPreparedPageDataToExecutor(): void
    {
        $prepared = $this->prepare(
            [
                $this->object('child', 'Child', 'parent'),
                $this->object('parent', 'Parent'),
            ],
            [
                'a-child' => $this->definition('child', 'child'),
                'z-parent' => $this->definition('parent', 'parent'),
            ],
        );
        $executor = new RecordingProvisioningPageExecutor();
        $identityMap = new InMemoryProvisioningIdentityMap();

        $report = $this->service->execute($prepared, $executor, $identityMap);

        self::assertSame('completed', $report->status());
        self::assertSame(2, $report->succeeded());
        self::assertSame(0, $report->failed());
        self::assertSame(['z-parent', 'a-child'], array_map(
            static fn (ProvisioningPageOperation $operation): string => $operation->provisioningPageId,
            $executor->operations,
        ));
        self::assertSame('Parent', $executor->operations[0]->title);
        self::assertSame('<p>parent</p>', $executor->operations[0]->content);
        self::assertSame('child', $executor->operations[1]->contentObjectId);
        self::assertSame('native-1', $executor->operations[1]->parentNativeId);
    }

    public function testRepeatedExecutionReusesPersistedNativeIdentifier(): void
    {
        $prepared = $this->prepare(
            [$this->object('home', 'Home')],
            ['home-page' => $this->definition('home', 'home')],
        );
        $executor = new RecordingProvisioningPageExecutor();
        $identityMap = new InMemoryProvisioningIdentityMap();

        $first = $this->service->execute($prepared, $executor, $identityMap);
        $second = $this->service->execute($prepared, $executor, $identityMap);

        self::assertSame('completed', $first->status());
        self::assertSame('completed', $second->status());
        self::assertSame([null, 'native-1'], $executor->providedNativeIds);
        self::assertSame(1, $executor->createdCount);
        self::assertSame('native-1', $identityMap->find('test-platform', 'test-provisioning', 'home-page'));
    }

    public function testContinuesWithIndependentPagesAfterAFormattedContentFailure(): void
    {
        $prepared = $this->prepare(
            [
                $this->object('broken', 'Broken'),
                $this->object('working', 'Working'),
            ],
            [
                'broken-page' => $this->definition('broken', 'broken'),
                'working-page' => $this->definition('working', 'working'),
            ],
            ['broken'],
        );
        $executor = new RecordingProvisioningPageExecutor();

        $report = $this->service->execute($prepared, $executor, new InMemoryProvisioningIdentityMap());

        self::assertSame('completed_with_errors', $report->status());
        self::assertSame(1, $report->succeeded());
        self::assertSame(1, $report->failed());
        self::assertSame('broken-page', $report->results()[0]['page_id']);
        self::assertSame('failed', $report->results()[0]['status']);
        self::assertSame('working-page', $report->results()[1]['page_id']);
        self::assertSame(['working-page'], array_map(
            static fn (ProvisioningPageOperation $operation): string => $operation->provisioningPageId,
            $executor->operations,
        ));
    }

    public function testDoesNotExecuteChildWhenItsParentPageFails(): void
    {
        $prepared = $this->prepare(
            [
                $this->object('child', 'Child', 'parent'),
                $this->object('parent', 'Parent'),
            ],
            [
                'a-child' => $this->definition('child', 'child'),
                'z-parent' => $this->definition('parent', 'parent'),
            ],
            ['parent'],
        );
        $executor = new RecordingProvisioningPageExecutor();

        $report = $this->service->execute($prepared, $executor, new InMemoryProvisioningIdentityMap());

        self::assertSame('failed', $report->status());
        self::assertSame(0, $report->succeeded());
        self::assertSame(2, $report->failed());
        self::assertSame('z-parent', $report->results()[0]['page_id']);
        self::assertSame('a-child', $report->results()[1]['page_id']);
        self::assertStringContainsString('Parent Provisioning page "z-parent"', $report->results()[1]['message']);
        self::assertSame([], $executor->operations);
    }

    public function testRetryReconcilesObjectCreatedBeforeIdentityMapWasStored(): void
    {
        $prepared = $this->prepare(
            [$this->object('home', 'Home')],
            ['home-page' => $this->definition('home', 'home')],
        );
        $executor = new RecordingProvisioningPageExecutor();
        $executor->failAfterCreatePageId = 'home-page';
        $identityMap = new InMemoryProvisioningIdentityMap();

        $first = $this->service->execute($prepared, $executor, $identityMap);

        self::assertSame('failed', $first->status());
        self::assertNull($identityMap->find('test-platform', 'test-provisioning', 'home-page'));

        $second = $this->service->execute($prepared, $executor, $identityMap);

        self::assertSame('completed', $second->status());
        self::assertSame(1, $executor->createdCount);
        self::assertSame(2, count($executor->operations));
        self::assertSame('native-1', $second->results()[0]['native_id']);
        self::assertSame('native-1', $identityMap->find('test-platform', 'test-provisioning', 'home-page'));
    }

    /**
     * @param list<ContentObject> $objects
     * @param array<string, array{content_object: string, slug: string, status: string}> $pages
     * @param list<string> $missingContentObjectIds
     */
    private function prepare(array $objects, array $pages, array $missingContentObjectIds = []): PreparedProvisioning
    {
        foreach ($objects as $object) {
            if (in_array($object->objectId(), $missingContentObjectIds, true)) {
                continue;
            }

            $path = $this->root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $object->fields()['content']);
            file_put_contents($path, '<p>' . $object->objectId() . '</p>');
        }

        $contentPackage = new ContentConfigurationPackage(
            new ContentPackageId('test-content'),
            $this->root,
            [],
            new DomainCollection(),
            new ContentObjectCollection($objects),
        );
        $provisioningPackage = new ProvisioningConfigurationPackage(
            new ProvisioningPackageId('test-provisioning'),
            new ContentPackageId('test-content'),
            $this->root,
            [],
            new DomainCollection([
                new ConfigurationDomain(
                    new DomainId('provisioning-definitions'),
                    ProvisioningDefinitionsConfiguration::fromArray(['pages' => $pages]),
                ),
            ]),
        );

        return new PreparedProvisioning($contentPackage, $provisioningPackage);
    }

    private function object(string $id, string $title, ?string $parentId = null): ContentObject
    {
        return new ContentObject(
            $id,
            'page',
            ['title' => $title, 'content' => 'pages/' . $id . '.html'],
            ['parent' => $parentId],
        );
    }

    /** @return array{content_object: string, slug: string, status: string} */
    private function definition(string $objectId, string $slug): array
    {
        return [
            'content_object' => $objectId,
            'slug' => $slug,
            'status' => 'published',
        ];
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}

final class RecordingProvisioningPageExecutor implements ProvisioningPageExecutorInterface
{
    /** @var list<ProvisioningPageOperation> */
    public array $operations = [];

    /** @var list<?string> */
    public array $providedNativeIds = [];

    /** @var array<string, string> */
    private array $nativeIdsByIdentity = [];

    public int $createdCount = 0;
    public ?string $failAfterCreatePageId = null;

    private bool $failureTriggered = false;

    public function platformId(): string
    {
        return 'test-platform';
    }

    public function upsert(ProvisioningPageOperation $operation, ?string $nativeId): string
    {
        $this->operations[] = $operation;
        $this->providedNativeIds[] = $nativeId;

        if ($nativeId !== null) {
            $resolvedId = $nativeId;
        } elseif (isset($this->nativeIdsByIdentity[$operation->identity()])) {
            $resolvedId = $this->nativeIdsByIdentity[$operation->identity()];
        } else {
            $resolvedId = 'native-' . ++$this->createdCount;
            $this->nativeIdsByIdentity[$operation->identity()] = $resolvedId;
        }

        if ($this->failAfterCreatePageId === $operation->provisioningPageId && !$this->failureTriggered) {
            $this->failureTriggered = true;
            throw new RuntimeException('Simulated failure after CMS object creation.');
        }

        return $resolvedId;
    }
}

final class InMemoryProvisioningIdentityMap implements ProvisioningIdentityMapInterface
{
    /** @var array<string, string> */
    private array $identifiers = [];

    public function find(string $platformId, string $provisioningPackageId, string $provisioningPageId): ?string
    {
        return $this->identifiers[$this->key($platformId, $provisioningPackageId, $provisioningPageId)] ?? null;
    }

    public function store(string $platformId, string $provisioningPackageId, string $provisioningPageId, string $nativeId): void
    {
        $this->identifiers[$this->key($platformId, $provisioningPackageId, $provisioningPageId)] = $nativeId;
    }

    private function key(string $platformId, string $provisioningPackageId, string $provisioningPageId): string
    {
        return implode(':', [$platformId, $provisioningPackageId, $provisioningPageId]);
    }
}
