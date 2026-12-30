<?php

declare(strict_types=1);

final class DevelopmentContentSyncPagesTest extends WP_UnitTestCase
{
    private const PROJECT_ID = 'pages-integration-test';

    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        do_action('rest_api_init', rest_get_server());
    }

    public function testCreatesSkipsUpdatesAndOverwritesManualChangesToManagedPages(): void
    {
        $page = [
            'id' => 'about',
            'title' => 'About us',
            'content' => '<p>Initial content</p>',
            'slug' => 'about',
            'status' => 'publish',
        ];

        $created = $this->synchronize([$page]);
        self::assertSame(200, $created->get_status());
        self::assertSame(1, $created->get_data()['summary']['succeeded']);

        $pageId = $this->managedPageId('about');
        self::assertGreaterThan(0, $pageId);
        self::assertSame('About us', get_the_title($pageId));
        self::assertSame('<p>Initial content</p>', get_post_field('post_content', $pageId));
        self::assertSame('publish', get_post_status($pageId));

        $repeat = $this->synchronize([$page]);
        self::assertSame(200, $repeat->get_status());
        self::assertSame(1, $repeat->get_data()['summary']['skipped']);
        self::assertSame($pageId, $this->managedPageId('about'));

        wp_update_post([
            'ID' => $pageId,
            'post_title' => 'Manually edited title',
            'post_content' => '<p>Manually edited content</p>',
        ]);

        $resynchronized = $this->synchronize([$page]);
        self::assertSame(200, $resynchronized->get_status());
        self::assertSame(1, $resynchronized->get_data()['summary']['succeeded']);
        self::assertSame('About us', get_the_title($pageId));
        self::assertSame('<p>Initial content</p>', get_post_field('post_content', $pageId));

        $updatedPage = [
            'id' => 'about',
            'title' => 'About our team',
            'content' => '<p>Updated content</p>',
            'slug' => 'our-team',
            'status' => 'draft',
        ];
        $updated = $this->synchronize([$updatedPage]);

        self::assertSame(200, $updated->get_status());
        self::assertSame(1, $updated->get_data()['summary']['succeeded']);
        self::assertSame($pageId, $this->managedPageId('about'));
        self::assertSame('About our team', get_the_title($pageId));
        self::assertSame('<p>Updated content</p>', get_post_field('post_content', $pageId));
        self::assertSame('our-team', get_post_field('post_name', $pageId));
        self::assertSame('draft', get_post_status($pageId));
    }

    public function testRestoresAllDeclaredPageFieldsAfterManualWordPressChanges(): void
    {
        add_filter('theme_page_templates', static function (array $templates): array {
            $templates['templates/landing.php'] = 'Landing';
            $templates['templates/manual.php'] = 'Manual';
            return $templates;
        });

        $pages = [
            [
                'id' => 'parent',
                'title' => 'Declared parent',
                'content' => '<p>Parent content</p>',
                'slug' => 'declared-parent',
                'status' => 'publish',
            ],
            [
                'id' => 'child',
                'title' => 'Declared child',
                'content' => '<p>Child content</p>',
                'slug' => 'declared-child',
                'status' => 'publish',
                'parent' => 'parent',
                'template' => 'templates/landing.php',
            ],
        ];

        $created = $this->synchronize($pages);
        self::assertSame(200, $created->get_status(), $this->formatSyncFailure($created));

        $parentId = $this->managedPageId('parent');
        $childId = $this->managedPageId('child');
        self::assertGreaterThan(0, $parentId);
        self::assertGreaterThan(0, $childId);
        self::assertSame($parentId, (int) get_post_field('post_parent', $childId));
        self::assertSame('templates/landing.php', get_post_meta($childId, '_wp_page_template', true));

        $unmanagedParentId = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Unmanaged parent',
        ]);

        $manualUpdate = wp_update_post([
            'ID' => $childId,
            'post_title' => 'Manually changed title',
            'post_content' => '<p>Manually changed content</p>',
            'post_name' => 'manually-changed-child',
            'post_status' => 'draft',
            'post_parent' => $unmanagedParentId,
        ], true);
        self::assertNotWPError($manualUpdate);
        update_post_meta($childId, '_wp_page_template', 'templates/manual.php');

        $resynchronized = $this->synchronize($pages);

        self::assertSame(200, $resynchronized->get_status());
        self::assertSame('Declared child', get_the_title($childId));
        self::assertSame('<p>Child content</p>', get_post_field('post_content', $childId));
        self::assertSame('declared-child', get_post_field('post_name', $childId));
        self::assertSame('publish', get_post_status($childId));
        self::assertSame($parentId, (int) get_post_field('post_parent', $childId));
        self::assertSame('templates/landing.php', get_post_meta($childId, '_wp_page_template', true));
        self::assertNotNull(get_post($unmanagedParentId));
        self::assertSame($childId, $this->managedPageId('child'));
    }

    public function testSynchronizesThreeLevelHierarchyAndUpdatesParentAndTemplate(): void
    {
        add_filter('theme_page_templates', static function (array $templates): array {
            $templates['templates/landing.php'] = 'Landing';
            $templates['templates/full-width.php'] = 'Full width';
            return $templates;
        });

        $pages = [
            ['id' => 'root', 'title' => 'Root', 'content' => '<p>Root</p>', 'slug' => 'root', 'status' => 'publish', 'template' => null],
            ['id' => 'middle', 'title' => 'Middle', 'content' => '<p>Middle</p>', 'slug' => 'middle', 'status' => 'publish', 'parent' => 'root', 'template' => 'templates/landing.php'],
            ['id' => 'leaf', 'title' => 'Leaf', 'content' => '<p>Leaf</p>', 'slug' => 'leaf', 'status' => 'publish', 'parent' => 'middle', 'template' => 'templates/landing.php'],
            ['id' => 'alternate-root', 'title' => 'Alternate root', 'content' => '<p>Alternate</p>', 'slug' => 'alternate-root', 'status' => 'publish', 'template' => null],
        ];

        $created = $this->synchronize($pages);
        self::assertSame(200, $created->get_status(), $this->formatSyncFailure($created));

        $rootId = $this->managedPageId('root');
        $middleId = $this->managedPageId('middle');
        $leafId = $this->managedPageId('leaf');
        $alternateRootId = $this->managedPageId('alternate-root');
        self::assertSame($rootId, (int) get_post_field('post_parent', $middleId));
        self::assertSame($middleId, (int) get_post_field('post_parent', $leafId));
        self::assertSame('templates/landing.php', get_post_meta($middleId, '_wp_page_template', true));
        self::assertSame('templates/landing.php', get_post_meta($leafId, '_wp_page_template', true));

        $pages[1]['parent'] = 'alternate-root';
        $pages[1]['template'] = 'templates/full-width.php';
        $pages[2]['template'] = null;
        $resynchronized = $this->synchronize($pages);

        self::assertSame(200, $resynchronized->get_status(), $this->formatSyncFailure($resynchronized));
        self::assertSame($alternateRootId, (int) get_post_field('post_parent', $middleId));
        self::assertSame($middleId, (int) get_post_field('post_parent', $leafId));
        self::assertSame('templates/full-width.php', get_post_meta($middleId, '_wp_page_template', true));
        self::assertSame('', get_post_meta($leafId, '_wp_page_template', true));
    }

    public function testRejectsPageDeclarationWithoutExplicitNullableTemplateField(): void
    {
        $response = $this->synchronizeDeclaration([
            'format_version' => 2,
            'project_id' => self::PROJECT_ID,
            'blog_id' => get_current_blog_id(),
            'pages' => [[
                'id' => 'page-without-template',
                'title' => 'Page',
                'content' => '<p>Page</p>',
                'slug' => 'page',
                'status' => 'publish',
            ]],
            'media' => [],
        ]);

        self::assertSame(422, $response->get_status());
        self::assertSame('templix_invalid_page', $response->get_data()['code']);
        self::assertStringContainsString('template is required', $response->get_data()['message']);
        self::assertSame(0, $this->managedPageId('page-without-template'));
    }

    public function testSynchronizesDeclarationProducedByThemeCoreExporter(): void
    {
        $packagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'templix-pages-contract-' . wp_generate_uuid4();
        self::assertTrue(mkdir($packagePath, 0777, true));
        file_put_contents($packagePath . '/home.html', '<h1>Home</h1>');
        file_put_contents($packagePath . '/child.html', '<p>Child page</p>');

        try {
            $contentPackage = new \Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage(
                new \Rombt\ThemeCore\ContentData\Configuration\ContentPackageId('pages-contract-content'),
                $packagePath,
                ['id' => 'pages-contract-content'],
                new \Rombt\ThemeCore\ThemeConfiguration\DomainCollection(),
                new \Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection([
                    new \Rombt\ThemeCore\ContentData\Objects\ContentObject(
                        'home-content',
                        'page',
                        ['title' => 'Home page', 'content' => 'home.html'],
                        [],
                    ),
                    new \Rombt\ThemeCore\ContentData\Objects\ContentObject(
                        'child-content',
                        'page',
                        ['title' => 'Child page', 'content' => 'child.html'],
                        ['parent' => 'home-content'],
                    ),
                ]),
            );

            $definitions = new \Rombt\ThemeCore\Provisioning\Configuration\ProvisioningDefinitionsConfiguration([
                'pages' => [
                    'home-page' => [
                        'content_object' => 'home-content',
                        'slug' => 'home',
                        'status' => 'publish',
                    ],
                    'child-page' => [
                        'content_object' => 'child-content',
                        'slug' => 'child',
                        'status' => 'draft',
                    ],
                ],
            ]);
            $provisioningPackage = new \Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage(
                new \Rombt\ThemeCore\Provisioning\Configuration\ProvisioningPackageId('pages-contract-site'),
                new \Rombt\ThemeCore\ContentData\Configuration\ContentPackageId('pages-contract-content'),
                $packagePath,
                ['id' => 'pages-contract-site'],
                new \Rombt\ThemeCore\ThemeConfiguration\DomainCollection([
                    new \Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain(
                        new \Rombt\ThemeCore\ThemeConfiguration\DomainId('provisioning-definitions'),
                        $definitions,
                    ),
                ]),
            );

            $declaration = (new \Rombt\ThemeCore\Provisioning\DevelopmentSync\DevelopmentSyncDeclarationExporter())->export(
                $contentPackage,
                $provisioningPackage,
                self::PROJECT_ID,
                get_current_blog_id(),
                ['child-content' => 'templates/child.php'],
            );

            $response = $this->synchronizeDeclaration($declaration->toArray());

            self::assertSame(200, $response->get_status(), $this->formatSyncFailure($response));
            $homeId = $this->managedPageId('home-page');
            $childId = $this->managedPageId('child-page');
            self::assertGreaterThan(0, $homeId);
            self::assertGreaterThan(0, $childId);
            self::assertSame('Home page', get_the_title($homeId));
            self::assertSame('<h1>Home</h1>', get_post_field('post_content', $homeId));
            self::assertSame('home', get_post_field('post_name', $homeId));
            self::assertSame('publish', get_post_status($homeId));
            self::assertSame('Child page', get_the_title($childId));
            self::assertSame('<p>Child page</p>', get_post_field('post_content', $childId));
            self::assertSame('child', get_post_field('post_name', $childId));
            self::assertSame('draft', get_post_status($childId));
            self::assertSame($homeId, (int) get_post_field('post_parent', $childId));
            self::assertSame('templates/child.php', get_post_meta($childId, '_wp_page_template', true));
        } finally {
            unlink($packagePath . '/home.html');
            unlink($packagePath . '/child.html');
            rmdir($packagePath);
        }
    }

    public function testDeletesStaleManagedPagesWithoutDeletingUnmanagedPages(): void
    {
        $created = $this->synchronize([[
            'id' => 'managed-page',
            'title' => 'Managed page',
            'content' => '<p>Managed</p>',
            'slug' => 'managed-page',
            'status' => 'publish',
        ]]);
        self::assertSame(200, $created->get_status());

        $managedPageId = $this->managedPageId('managed-page');
        $unmanagedPageId = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Unmanaged page',
        ]);

        $deleted = $this->synchronize([]);

        self::assertSame(200, $deleted->get_status());
        self::assertNull(get_post($managedPageId));
        self::assertNotNull(get_post($unmanagedPageId));
        self::assertSame(1, $deleted->get_data()['summary']['succeeded']);
    }

    public function testOwnershipMetadataFailureCleansUpNewPageAndRetryDoesNotDuplicate(): void
    {
        $stale = $this->synchronize([[
            'id' => 'stale-page',
            'title' => 'Stale page',
            'content' => '<p>Stale</p>',
            'slug' => 'stale-page',
            'status' => 'publish',
        ]]);
        self::assertSame(200, $stale->get_status());
        $staleId = $this->managedPageId('stale-page');

        $rejectProjectOwnership = static function ($check, int $objectId, string $metaKey) {
            return $metaKey === '_templix_sync_project' ? false : $check;
        };
        add_filter('add_post_metadata', $rejectProjectOwnership, 10, 3);
        try {
            $failed = $this->synchronize([[
                'id' => 'new-page',
                'title' => 'New page',
                'content' => '<p>New</p>',
                'slug' => 'new-page',
                'status' => 'publish',
            ]]);
        } finally {
            remove_filter('add_post_metadata', $rejectProjectOwnership, 10);
        }

        self::assertSame(207, $failed->get_status());
        self::assertSame(1, $failed->get_data()['summary']['failed']);
        self::assertSame(0, $this->managedPageId('new-page'));
        self::assertNotNull(get_post($staleId));
        self::assertCount(0, get_posts([
            'post_type' => 'page',
            'post_status' => 'any',
            'name' => 'new-page',
        ]));

        $retried = $this->synchronize([[
            'id' => 'new-page',
            'title' => 'New page',
            'content' => '<p>New</p>',
            'slug' => 'new-page',
            'status' => 'publish',
        ]]);
        self::assertSame(200, $retried->get_status());
        $newId = $this->managedPageId('new-page');
        self::assertGreaterThan(0, $newId);
        self::assertSame($newId, $this->managedPageId('new-page'));
        self::assertNull(get_post($staleId));
    }

    public function testPageTemplatePersistenceFailureIsReportedAndCanBeRetried(): void
    {
        $this->synchronize([[
            'id' => 'stale-template-page',
            'title' => 'Stale template page',
            'content' => '<p>Stale</p>',
            'slug' => 'stale-template-page',
            'status' => 'publish',
        ]]);
        $staleId = $this->managedPageId('stale-template-page');

        $rejectTemplateWrite = static function ($check, int $objectId, string $metaKey) {
            return $metaKey === '_wp_page_template' ? false : $check;
        };
        add_filter('update_post_metadata', $rejectTemplateWrite, 10, 3);
        try {
            $failed = $this->synchronize([[
                'id' => 'template-page',
                'title' => 'Template page',
                'content' => '<p>Template</p>',
                'slug' => 'template-page',
                'status' => 'publish',
                'template' => 'templates/landing.php',
            ]]);
        } finally {
            remove_filter('update_post_metadata', $rejectTemplateWrite, 10);
        }

        self::assertSame(207, $failed->get_status());
        self::assertSame(1, $failed->get_data()['summary']['failed']);
        $pageId = $this->managedPageId('template-page');
        self::assertGreaterThan(0, $pageId);
        self::assertSame('', get_post_meta($pageId, '_wp_page_template', true));
        self::assertNotNull(get_post($staleId));

        $retried = $this->synchronize([[
            'id' => 'template-page',
            'title' => 'Template page',
            'content' => '<p>Template</p>',
            'slug' => 'template-page',
            'status' => 'publish',
            'template' => 'templates/landing.php',
        ]]);
        self::assertSame(200, $retried->get_status(), $this->formatSyncFailure($retried));
        self::assertSame('templates/landing.php', get_post_meta($pageId, '_wp_page_template', true));
        self::assertNull(get_post($staleId));
        self::assertSame($pageId, $this->managedPageId('template-page'));
    }

    public function testStalePageDeletionFailureCanBeRetried(): void
    {
        $this->synchronize([[
            'id' => 'delete-retry-page',
            'title' => 'Delete retry page',
            'content' => '<p>Delete me</p>',
            'slug' => 'delete-retry-page',
            'status' => 'publish',
        ]]);
        $pageId = $this->managedPageId('delete-retry-page');
        self::assertGreaterThan(0, $pageId);

        $rejectDeletion = static function ($delete, WP_Post $post) use ($pageId) {
            return (int) $post->ID === $pageId ? false : $delete;
        };
        add_filter('pre_delete_post', $rejectDeletion, 10, 2);
        try {
            $failed = $this->synchronize([]);
        } finally {
            remove_filter('pre_delete_post', $rejectDeletion, 10);
        }

        self::assertSame(207, $failed->get_status());
        self::assertNotNull(get_post($pageId));

        $retried = $this->synchronize([]);
        self::assertSame(200, $retried->get_status(), $this->formatSyncFailure($retried));
        self::assertNull(get_post($pageId));
    }

    public function testPartialFailurePreservesStalePagesAndCanBeRetried(): void
    {
        $this->synchronize([[
            'id' => 'stale-page',
            'title' => 'Stale page',
            'content' => '<p>Stale</p>',
            'slug' => 'stale-page',
            'status' => 'publish',
        ]]);
        $stalePageId = $this->managedPageId('stale-page');
        self::assertGreaterThan(0, $stalePageId);

        $partial = $this->synchronize([[
            'id' => 'child',
            'title' => 'Child page',
            'content' => '<p>Child</p>',
            'slug' => 'child',
            'status' => 'publish',
            'parent' => 'parent',
        ]]);

        self::assertSame(207, $partial->get_status());
        self::assertSame('partial', $partial->get_data()['status']);
        self::assertSame(1, $partial->get_data()['summary']['failed']);
        self::assertGreaterThan(0, $this->managedPageId('child'));
        self::assertNotNull(get_post($stalePageId));

        $retried = $this->synchronize([
            [
                'id' => 'parent',
                'title' => 'Parent page',
                'content' => '<p>Parent</p>',
                'slug' => 'parent',
                'status' => 'publish',
            ],
            [
                'id' => 'child',
                'title' => 'Child page',
                'content' => '<p>Child</p>',
                'slug' => 'child',
                'status' => 'publish',
                'parent' => 'parent',
            ],
        ]);

        self::assertSame(200, $retried->get_status());
        self::assertSame('complete', $retried->get_data()['status']);
        self::assertNull(get_post($stalePageId));

        $parentId = $this->managedPageId('parent');
        $childId = $this->managedPageId('child');
        self::assertGreaterThan(0, $parentId);
        self::assertGreaterThan(0, $childId);
        self::assertSame($parentId, (int) get_post_field('post_parent', $childId));
    }


    public function testPersistsSupportedNativeWordPressPageStatusesWithoutTranslation(): void
    {
        foreach (['publish', 'draft', 'pending', 'private'] as $status) {
            $identity = 'status-' . $status;
            $response = $this->synchronize([[
                'id' => $identity,
                'title' => 'Status test',
                'content' => '<p>Status test</p>',
                'slug' => $identity,
                'status' => $status,
            ]]);

            self::assertSame(200, $response->get_status(), $this->formatSyncFailure($response));
            self::assertSame($status, get_post_status($this->managedPageId($identity)));
        }
    }

    public function testRejectsLegacyAbstractPageStatus(): void
    {
        $response = $this->synchronizeDeclaration([
            'format_version' => 2,
            'project_id' => self::PROJECT_ID,
            'blog_id' => get_current_blog_id(),
            'pages' => [[
                'id' => 'legacy-status',
                'title' => 'Legacy status',
                'content' => '<p>Legacy</p>',
                'slug' => 'legacy-status',
                'status' => 'published',
                'template' => null,
            ]],
            'media' => [],
        ]);

        self::assertSame(422, $response->get_status());
        self::assertSame('templix_invalid_page', $response->get_data()['code']);
        self::assertSame(0, $this->managedPageId('legacy-status'));
    }


    public function testRejectsLegacyDeclarationFormatVersion(): void
    {
        $response = $this->synchronizeDeclaration([
            'format_version' => 1,
            'project_id' => self::PROJECT_ID,
            'blog_id' => get_current_blog_id(),
            'pages' => [],
            'media' => [],
        ]);

        self::assertSame(422, $response->get_status());
        self::assertSame('templix_contract_version', $response->get_data()['code']);
    }

    private function formatSyncFailure(WP_REST_Response $response): string
    {
        return wp_json_encode($response->get_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            ?: 'Unable to encode Development Content Sync response.';
    }

    private function synchronize(array $pages): WP_REST_Response
    {
        return $this->synchronizeDeclaration([
            'format_version' => 2,
            'project_id' => self::PROJECT_ID,
            'blog_id' => get_current_blog_id(),
            'pages' => array_map(static fn (array $page): array => $page + ['template' => null], $pages),
            'media' => [],
        ]);
    }

    private function synchronizeDeclaration(array $declaration): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/templix-sync/v1/synchronize');
        $request->set_header('content-type', 'application/json');
        $request->set_body(wp_json_encode($declaration));

        $response = rest_do_request($request);
        self::assertInstanceOf(WP_REST_Response::class, $response);

        return $response;
    }

    private function managedPageId(string $identity): int
    {
        $ids = get_posts([
            'post_type' => 'page',
            'post_status' => 'any',
            'numberposts' => 1,
            'fields' => 'ids',
            'meta_query' => [
                ['key' => '_templix_sync_project', 'value' => self::PROJECT_ID],
                ['key' => '_templix_sync_identity', 'value' => $identity],
            ],
        ]);

        return isset($ids[0]) ? (int) $ids[0] : 0;
    }
}
