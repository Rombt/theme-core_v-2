<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Platform\WordPress\DemoImport;

use InvalidArgumentException;
use RuntimeException;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\FormattedContentResourceResolver;
use Rombt\ThemeCore\ContentData\Objects\MediaResourceResolver;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPlatformMappingsThemeConcept;
use Rombt\ThemeCore\Platform\RenderingArchitecture;
use Rombt\ThemeCore\Provisioning\Configuration\ProvisioningConfigurationPackage;
use Rombt\ThemeCore\Resources\AssetResourcePathResolver;
use Rombt\ThemeCore\ThemeIR\Domains\Assets\AssetIr;
use Rombt\ThemeCore\ThemeIR\ThemeIR;

final readonly class WordPressDemoContentPackageGenerator
{
    private const string ASSET_URL_TOKEN = '__THEME_CORE_THEME_ASSET_BASE_URL__';

    private const array MIME_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];

    public function __construct(
        private WordPressWxrGenerator $wxrGenerator = new WordPressWxrGenerator(),
        private FormattedContentResourceResolver $contentResources = new FormattedContentResourceResolver(),
        private MediaResourceResolver $mediaResources = new MediaResourceResolver(),
        private AssetResourcePathResolver $assetResources = new AssetResourcePathResolver(),
    ) {
    }

    /**
     * @param array<string, mixed> $demoConfiguration
     * @return array{xml:string,integration:string,media_files:list<array{id:string,path:string,content:string}>}
     */
    public function generate(
        ContentConfigurationPackage $contentPackage,
        ProvisioningConfigurationPackage $provisioningPackage,
        ThemeIR $themeIr,
        string $themePackageId,
        string $resourcePackage,
        string $resourcePackagePrefix,
        string $architecture,
        string $siteName,
        string $textDomain,
        array $demoConfiguration,
    ): array {
        if ($architecture !== RenderingArchitecture::Classic->value) {
            throw new RuntimeException('WordPress Demo Content Import currently supports the Classic architecture only.');
        }

        if ($contentPackage->id()->value() !== $provisioningPackage->contentPackageId()->value()) {
            throw new InvalidArgumentException('Content and Provisioning packages reference different Content Configuration Packages.');
        }

        $platformMappings = $themeIr->get('content.platform_mappings');
        if (!$platformMappings instanceof ContentPlatformMappingsThemeConcept) {
            throw new RuntimeException('Resolved WordPress Content Platform Mappings are unavailable.');
        }

        $assetIr = $themeIr->concept(AssetIr::class);
        if (!$assetIr instanceof AssetIr) {
            throw new RuntimeException('Resolved Theme Assets are unavailable.');
        }

        $assetMap = $this->buildImageAssetMap(
            $assetIr,
            $resourcePackage,
            $resourcePackagePrefix,
            $architecture,
        );
        $mediaMap = $this->buildMediaObjectMap($contentPackage);

        $definitions = $provisioningPackage->definitions()->pages();
        if ($definitions === []) {
            throw new RuntimeException('Provisioning Definitions must contain at least one page for a WordPress demo import.');
        }

        $pageByObject = [];
        foreach ($definitions as $pageId => $definition) {
            $pageByObject[$definition['content_object']] = $pageId;
        }

        $orderedPageIds = $this->orderPages(
            $definitions,
            $contentPackage->contentObjects()->all(),
            $pageByObject,
        );

        $attachmentIds = [];
        $attachments = [];
        $mediaFiles = [];
        $pages = [];

        foreach ($orderedPageIds as $position => $pageId) {
            $definition = $definitions[$pageId];
            $objectId = $definition['content_object'];
            $object = $contentPackage->contentObjects()->get($objectId);

            if ($object->contentType() !== 'page') {
                throw new RuntimeException(sprintf('WordPress demo import does not support Content Type "%s" for object "%s".', $object->contentType(), $objectId));
            }

            $fields = $object->fields();
            $title = $fields['title'] ?? null;
            if (!is_string($title) || trim($title) === '') {
                throw new RuntimeException(sprintf('Content Object "%s" must provide a non-empty string title.', $objectId));
            }

            $content = '';
            $contentPath = $fields['content'] ?? null;
            if ($contentPath !== null) {
                if (!is_string($contentPath)) {
                    throw new RuntimeException(sprintf('Content Object "%s" has an invalid formatted_content path.', $objectId));
                }

                $resolved = $this->contentResources->resolve($contentPackage->path(), $contentPath);
                if ($resolved === null) {
                    throw new RuntimeException(sprintf('Formatted content resource "%s" for Content Object "%s" is unavailable.', $contentPath, $objectId));
                }

                $content = file_get_contents($resolved);
                if ($content === false) {
                    throw new RuntimeException(sprintf('Formatted content resource "%s" could not be read.', $contentPath));
                }
            }

            $content = $this->rewriteImageReferences($content, $assetMap, $mediaMap, $attachmentIds, $attachments, $mediaFiles);

            $parentObjectId = $object->relationships()['parent'] ?? null;
            $parentPageId = is_string($parentObjectId) ? ($pageByObject[$parentObjectId] ?? null) : null;
            $parentNativeId = 0;
            if ($parentPageId !== null) {
                $parentPosition = array_search($parentPageId, $orderedPageIds, true);
                if (!is_int($parentPosition)) {
                    throw new RuntimeException(sprintf('Parent Provisioning page "%s" is not present in the resolved page order.', $parentPageId));
                }
                $parentNativeId = 1001 + $parentPosition;
            }

            $template = $platformMappings->templateIdentifier($objectId);
            if ($template === null) {
                throw new RuntimeException(sprintf('WordPress Page template mapping for Content Object "%s" is missing.', $objectId));
            }

            $status = match ($definition['status']) {
                'published' => 'publish',
                'draft', 'unpublished' => 'draft',
                default => throw new RuntimeException(sprintf('Unsupported Provisioning status "%s" for WordPress.', $definition['status'])),
            };

            $pages[] = [
                'id' => 1001 + $position,
                'object_id' => $objectId,
                'slug' => $definition['slug'],
                'status' => $status,
                'title' => $title,
                'content' => $content,
                'parent_id' => $parentNativeId,
                'template' => $template,
            ];
        }

        $attachments = array_values($attachments);
        usort($attachments, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        $name = is_string($demoConfiguration['name'] ?? null) && trim($demoConfiguration['name']) !== ''
            ? trim($demoConfiguration['name'])
            : $siteName;

        return [
            'xml' => $this->wxrGenerator->generate(
                $themePackageId . ':' . $contentPackage->id()->value() . ':' . $provisioningPackage->id()->value(),
                $name,
                $pages,
                $attachments,
            ),
            'integration' => $this->renderIntegration(
                $textDomain,
                $name,
                $provisioningPackage->definitions()->frontPage(),
                $definitions,
                $demoConfiguration['menu'] ?? null,
            ),
            'media_files' => array_values($mediaFiles)
        ];
    }


    /**
     * @return array<string, array{source:string,destination:string,mime_type:string,title:string,alt:string,caption:string,description:string}>
     */
    private function buildMediaObjectMap(ContentConfigurationPackage $contentPackage): array
    {
        $map = [];
        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $extensionsByMime = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/gif' => ['gif'],
            'image/webp' => ['webp'],
        ];

        foreach ($contentPackage->contentObjects()->all() as $object) {
            if ($object->contentType() !== 'media') {
                continue;
            }

            $fields = $object->fields();
            $file = $fields['file'] ?? null;
            $mimeType = $fields['mime_type'] ?? null;
            if (!is_string($file) || $file === '' || !is_string($mimeType) || $mimeType === '') {
                throw new RuntimeException(sprintf('Media Content Object "%s" must define file and mime_type.', $object->objectId()));
            }

            $source = $this->mediaResources->resolve($contentPackage->path(), $file);
            $detectedMimeType = $fileInfo->file($source);
            if (!is_string($detectedMimeType) || $detectedMimeType !== $mimeType) {
                throw new RuntimeException(sprintf(
                    'Media Content Object "%s" declares MIME type "%s", but its file is "%s".',
                    $object->objectId(),
                    $mimeType,
                    is_string($detectedMimeType) ? $detectedMimeType : 'unknown',
                ));
            }

            $fileName = $fields['file_name'] ?? basename($file);
            $extension = is_string($fileName) ? strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) : '';
            if (
                !is_string($fileName)
                || trim($fileName) === ''
                || $fileName !== trim($fileName)
                || str_contains($fileName, '/')
                || str_contains($fileName, '\\')
                || in_array($fileName, ['.', '..'], true)
                || str_ends_with($fileName, '.')
                || str_ends_with($fileName, ' ')
                || preg_match('/[<>:"\/\\\\|?*\x00-\x1f\x7f]/', $fileName) === 1
                || preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $fileName) === 1
                || !in_array($extension, $extensionsByMime[$mimeType] ?? [], true)
            ) {
                throw new RuntimeException(sprintf('Media Content Object "%s" has an invalid file_name or MIME extension.', $object->objectId()));
            }

            $title = $fields['title'] ?? pathinfo($fileName, PATHINFO_FILENAME);
            $alt = $fields['alt'] ?? $title;
            $caption = $fields['caption'] ?? '';
            $description = $fields['description'] ?? '';
            if (!is_string($title) || !is_string($alt) || !is_string($caption) || !is_string($description)) {
                throw new RuntimeException(sprintf('Media Content Object "%s" metadata fields must be strings.', $object->objectId()));
            }

            $map[$object->objectId()] = [
                'source' => $source,
                'destination' => 'ocdi/media/' . $object->objectId() . '/' . $fileName,
                'mime_type' => $mimeType,
                'title' => $title,
                'alt' => $alt,
                'caption' => $caption,
                'description' => $description,
            ];
        }

        return $map;
    }

    /**
     * @return array<string, array{source:string,destination:string,mime_type:string,title:string}>
     */
    private function buildImageAssetMap(
        AssetIr $assetIr,
        string $resourcePackage,
        string $resourcePackagePrefix,
        string $architecture,
    ): array {
        $map = [];
        $root = realpath($resourcePackage);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Theme resource package directory cannot be resolved for media import.');
        }

        foreach ($assetIr->assets() as $asset) {
            if ($asset->type()->value !== 'image') {
                continue;
            }

            foreach ($asset->resource()->files() as $file) {
                $extension = strtolower(pathinfo($file->path(), PATHINFO_EXTENSION));
                $mimeType = self::MIME_TYPES[$extension] ?? null;
                if ($mimeType === null) {
                    continue;
                }

                $source = $this->assetResources->resolve(
                    $resourcePackage,
                    $asset->resource()->path(),
                    $architecture,
                    $file->path(),
                );
                $realSource = realpath($source);
                if ($realSource === false || !is_file($realSource) || !is_readable($realSource) || !$this->isWithin($realSource, $root)) {
                    throw new RuntimeException(sprintf('Theme image asset "%s" is missing, unreadable or outside the resource package.', $file->path()));
                }

                $destination = $file->destPath() ?? $asset->destPath();
                $this->assertRelativePath($destination, 'Theme image asset destination');

                $sourceReference = trim($resourcePackagePrefix, '/') . '/'
                    . trim($asset->resource()->path(), '/') . '/'
                    . trim($architecture, '/') . '/'
                    . trim($file->path(), '/');
                $entry = [
                    'source' => $realSource,
                    'destination' => $destination,
                    'mime_type' => $mimeType,
                    'title' => pathinfo($destination, PATHINFO_FILENAME),
                ];
                $map[$this->normalizeReference($sourceReference)] = $entry;
                $map[$this->normalizeReference(
                    trim($asset->resource()->path(), '/') . '/' . trim($architecture, '/') . '/' . trim($file->path(), '/'),
                )] = $entry;
            }
        }

        return $map;
    }

    /**
     * @param array<string, array{source:string,destination:string,mime_type:string,title:string}> $assetMap
     * @param array<string, int> $attachmentIds
     * @param array<string, array{id:int,path:string,mime_type:string,title:string}> $attachments
     */
    /**
     * @param array<string, array{source:string,destination:string,mime_type:string,title:string}> $assetMap
     * @param array<string, array{source:string,destination:string,mime_type:string,title:string,alt:string,caption:string,description:string}> $mediaMap
     * @param array<string, int> $attachmentIds
     * @param array<string, array{id:int,path:string,mime_type:string,title:string,alt:string,caption:string,description:string}> $attachments
     * @param array<string, array{id:string,path:string,content:string}> $mediaFiles
     */
    private function rewriteImageReferences(
        string $html,
        array $assetMap,
        array $mediaMap,
        array &$attachmentIds,
        array &$attachments,
        array &$mediaFiles,
    ): string {
        $result = preg_replace_callback(
            '/<img\b[^>]*>/i',
            function (array $match) use ($assetMap, $mediaMap, &$attachmentIds, &$attachments, &$mediaFiles): string {
                $tag = $match[0];
                if (preg_match('/\bsrc\s*=\s*(["\'])(.*?)\1/is', $tag, $srcMatch) !== 1) {
                    return $tag;
                }

                $sourceUrl = html_entity_decode($srcMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($this->isExternalUrl($sourceUrl)) {
                    return $tag;
                }

                $mediaId = null;
                $mediaSource = null;
                if (preg_match('/\A\{\{media:([a-zA-Z0-9._:-]{1,191})\}\}\z/', trim($sourceUrl), $mediaMatch) === 1) {
                    $mediaId = $mediaMatch[1];
                    $asset = $mediaMap[$mediaId] ?? null;
                    if ($asset === null) {
                        throw new RuntimeException(sprintf('Formatted content references undeclared Media Content Object "%s".', $mediaId));
                    }
                    $mediaSource = $asset['source'];
                } else {
                    $path = parse_url($sourceUrl, PHP_URL_PATH);
                    if (!is_string($path) || $path === '') {
                        throw new RuntimeException(sprintf('Image source "%s" is not a supported local Theme Asset or Media reference.', $sourceUrl));
                    }

                    $key = $this->normalizeReference($path);
                    $asset = $assetMap[$key] ?? null;
                    if ($asset === null) {
                        throw new RuntimeException(sprintf('Local image "%s" referenced by formatted content is not a registered, supported Theme Image Asset.', $sourceUrl));
                    }
                }

                $destination = $asset['destination'];
                if (!isset($attachmentIds[$destination])) {
                    $attachmentId = 2001 + count($attachmentIds);
                    $attachmentIds[$destination] = $attachmentId;
                    $attachments[$destination] = [
                        'id' => $attachmentId,
                        'path' => $destination,
                        'mime_type' => $asset['mime_type'],
                        'title' => $asset['title'],
                        'alt' => $asset['alt'] ?? $asset['title'],
                        'caption' => $asset['caption'] ?? '',
                        'description' => $asset['description'] ?? '',
                    ];

                    if ($mediaId !== null && is_string($mediaSource)) {
                        $bytes = file_get_contents($mediaSource);
                        if ($bytes === false || $bytes === '') {
                            throw new RuntimeException(sprintf('Media file for Content Object "%s" could not be read.', $mediaId));
                        }
                        $mediaFiles[$destination] = [
                            'id' => $mediaId,
                            'path' => $destination,
                            'content' => $bytes,
                        ];
                    }
                }

                $attachmentId = $attachmentIds[$destination];
                $replacementUrl = self::ASSET_URL_TOKEN . '/' . str_replace('%2F', '/', rawurlencode($destination));
                $tag = preg_replace(
                    '/\bsrc\s*=\s*(["\'])(.*?)\1/is',
                    'src="' . $replacementUrl . '"',
                    $tag,
                    1,
                ) ?? $tag;

                if (preg_match('/\bclass\s*=\s*(["\'])(.*?)\1/is', $tag, $classMatch) === 1) {
                    $classes = preg_split('/\s+/', trim($classMatch[2])) ?: [];
                    $className = 'wp-image-' . $attachmentId;
                    if (!in_array($className, $classes, true)) {
                        $classes[] = $className;
                    }
                    $tag = preg_replace(
                        '/\bclass\s*=\s*(["\'])(.*?)\1/is',
                        'class="' . implode(' ', array_filter($classes, 'strlen')) . '"',
                        $tag,
                        1,
                    ) ?? $tag;
                } else {
                    $className = 'wp-image-' . $attachmentId;
                    $tag = preg_replace('/\s*\/?>$/', ' class="' . $className . '"$0', $tag, 1) ?? $tag;
                }

                return $tag;
            },
            $html,
        );

        if ($result === null) {
            throw new RuntimeException('Formatted content HTML could not be processed for Media Attachment references.');
        }

        return $result;
    }

    private function isExternalUrl(string $url): bool
    {
        return preg_match('/\A(?:https?:|data:|blob:|\/\/|#)/i', trim($url)) === 1;
    }

    private function normalizeReference(string $path): string
    {
        $path = html_entity_decode($path, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');
        while (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }

        if (str_contains($path, '../') || str_contains($path, "\0")) {
            throw new RuntimeException(sprintf('Unsafe image path "%s" in formatted content.', $path));
        }

        return $path;
    }

    private function assertRelativePath(string $path, string $label): void
    {
        $normalized = str_replace('\\', '/', $path);
        $segments = explode('/', $normalized);
        if (
            $normalized === ''
            || str_starts_with($normalized, '/')
            || preg_match('/\A[A-Za-z]:/', $normalized) === 1
            || in_array('', $segments, true)
            || in_array('.', $segments, true)
            || in_array('..', $segments, true)
        ) {
            throw new RuntimeException(sprintf('%s must be a safe relative POSIX path; got "%s".', $label, $path));
        }
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim($path, '/\\');
        $root = rtrim($root, '/\\');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }

    /**
     * @param array<string, array{content_object:string,slug:string,status:string}> $definitions
     * @param array<string, ContentObject> $objects
     * @param array<string, string> $pageByObject
     * @return list<string>
     */
    private function orderPages(array $definitions, array $objects, array $pageByObject): array
    {
        $ordered = [];
        $visiting = [];
        $visited = [];
        $visit = function (string $pageId) use (&$visit, &$ordered, &$visiting, &$visited, $definitions, $objects, $pageByObject): void {
            if (isset($visited[$pageId])) {
                return;
            }
            if (isset($visiting[$pageId])) {
                throw new RuntimeException(sprintf('Page parent relationship contains a cycle at "%s".', $pageId));
            }

            $visiting[$pageId] = true;
            $objectId = $definitions[$pageId]['content_object'];
            $object = $objects[$objectId] ?? null;
            if (!$object instanceof ContentObject) {
                throw new RuntimeException(sprintf('Provisioning page "%s" references missing Content Object "%s".', $pageId, $objectId));
            }

            $parentObjectId = $object->relationships()['parent'] ?? null;
            if (is_string($parentObjectId)) {
                $parentPageId = $pageByObject[$parentObjectId] ?? null;
                if ($parentPageId === null) {
                    throw new RuntimeException(sprintf('Parent Content Object "%s" has no Provisioning page declaration.', $parentObjectId));
                }
                $visit($parentPageId);
            }

            unset($visiting[$pageId]);
            $visited[$pageId] = true;
            $ordered[] = $pageId;
        };

        $pageIds = array_keys($definitions);
        sort($pageIds, SORT_STRING);
        foreach ($pageIds as $pageId) {
            $visit($pageId);
        }

        return $ordered;
    }

    /**
     * @param array<string, array{content_object:string,slug:string,status:string}> $definitions
     */
    private function renderIntegration(
        string $textDomain,
        string $demoName,
        ?string $frontPageId,
        array $definitions,
        mixed $menuConfiguration,
    ): string {
        $prefix = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', $textDomain) ?? 'theme');
        if ($prefix === '' || preg_match('/\A[a-z_]/', $prefix) !== 1) {
            $prefix = 'theme_' . $prefix;
        }
        $prefix = 'tc2_' . trim($prefix, '_');
        $functionBase = $prefix . '_ocdi';

        $frontPageSlug = null;
        if ($frontPageId !== null) {
            if (!isset($definitions[$frontPageId])) {
                throw new RuntimeException(sprintf('Provisioning front_page "%s" does not reference a declared page.', $frontPageId));
            }
            $frontPageSlug = $definitions[$frontPageId]['slug'];
        }

        $menu = null;
        if ($menuConfiguration !== null) {
            if (!is_array($menuConfiguration)) {
                throw new InvalidArgumentException('demo_import.menu must be an array when provided.');
            }
            if (array_diff(array_keys($menuConfiguration), ['name', 'location', 'items']) !== []) {
                throw new InvalidArgumentException('demo_import.menu contains unsupported configuration keys.');
            }

            $name = $menuConfiguration['name'] ?? null;
            $location = $menuConfiguration['location'] ?? null;
            $items = $menuConfiguration['items'] ?? null;
            if (
                !is_string($name)
                || trim($name) === ''
                || !is_string($location)
                || preg_match('/\\A[a-z0-9_-]+\\z/i', $location) !== 1
                || !is_array($items)
                || !array_is_list($items)
            ) {
                throw new InvalidArgumentException('demo_import.menu requires a non-empty name, a valid menu location and a list of Provisioning Page IDs.');
            }

            $menuItems = [];
            $seenMenuItems = [];
            foreach ($items as $item) {
                if (!is_string($item) || !isset($definitions[$item])) {
                    throw new InvalidArgumentException(sprintf('demo_import.menu references unknown Provisioning page "%s".', is_scalar($item) ? (string) $item : ''));
                }
                if (isset($seenMenuItems[$item])) {
                    throw new InvalidArgumentException(sprintf('demo_import.menu contains duplicate Provisioning page "%s".', $item));
                }
                $seenMenuItems[$item] = true;
                $menuItems[] = $definitions[$item]['slug'];
            }
            $menu = [
                'name' => $name,
                'location' => $location,
                'items' => $menuItems,
            ];
        }

        $settings = var_export([
            'name' => $demoName,
            'front_page_slug' => $frontPageSlug,
            'menu' => $menu,
        ], true);
        $transient = $functionBase . '_temp_files_';

        return "<?php\n\ndeclare(strict_types=1);\n\n"
            . "defined('ABSPATH') || exit;\n\n"
            . "\$" . "settings = " . $settings . ";\n\n"
            . "add_filter('ocdi/import_files', static function (array \$imports) use (\$settings): array {\n"
            . "    \$uploads = wp_upload_dir();\n"
            . "    if (!is_array(\$uploads) || !empty(\$uploads['error']) || !is_string(\$uploads['basedir'] ?? null)) {\n"
            . "        return \$imports;\n"
            . "    }\n"
            . "    \$directory = trailingslashit(\$uploads['basedir']) . 'theme-core-demo-import';\n"
            . "    if (!wp_mkdir_p(\$directory)) {\n"
            . "        return \$imports;\n"
            . "    }\n"
            . "    \$source = get_theme_file_path('ocdi/demo-content.xml');\n"
            . "    if (!is_readable(\$source)) {\n"
            . "        return \$imports;\n"
            . "    }\n"
            . "    \$xml = file_get_contents(\$source);\n"
            . "    if (!is_string(\$xml)) {\n"
            . "        return \$imports;\n"
            . "    }\n"
            . "    \$xml = str_replace('" . self::ASSET_URL_TOKEN . "', untrailingslashit(get_theme_file_uri()), \$xml);\n"
            . "    \$filename = wp_unique_filename(\$directory, 'demo-content.xml');\n"
            . "    \$temporaryFile = trailingslashit(\$directory) . \$filename;\n"
            . "    if (file_put_contents(\$temporaryFile, \$xml, LOCK_EX) === false) {\n"
            . "        @unlink(\$temporaryFile);\n"
            . "        return \$imports;\n"
            . "    }\n"
            . "    \$key = '" . $transient . "' . get_current_blog_id();\n"
            . "    \$files = get_transient(\$key);\n"
            . "    \$files = is_array(\$files) ? \$files : [];\n"
            . "    \$files[] = \$temporaryFile;\n"
            . "    set_transient(\$key, array_values(array_unique(\$files)), DAY_IN_SECONDS);\n"
            . "    \$imports[] = [\n"
            . "        'import_file_name' => \$settings['name'],\n"
            . "        'local_import_file' => \$temporaryFile,\n"
            . "        'import_notice' => __('Demo content and media will be imported into the current site.', '"
            . addslashes($textDomain)
            . "'),\n"
            . "    ];\n"
            . "    return \$imports;\n"
            . "});\n\n"
            . "add_filter('ocdi/importer_options', static function (array \$options): array {\n"
            . "    \$options['default_author'] = get_current_user_id();\n"
            . "    return \$options;\n"
            . "});\n\n"
            . "add_action('ocdi/after_import', static function () use (\$settings): void {\n"
            . "    if (is_string(\$settings['front_page_slug']) && \$settings['front_page_slug'] !== '') {\n"
            . "        \$frontPage = get_page_by_path(\$settings['front_page_slug'], OBJECT, 'page');\n"
            . "        if (\$frontPage instanceof WP_Post) {\n"
            . "            update_option('show_on_front', 'page');\n"
            . "            update_option('page_on_front', (int) \$frontPage->ID);\n"
            . "        }\n"
            . "    }\n"
            . "    if (is_array(\$settings['menu'])) {\n"
            . "        \$menuId = wp_create_nav_menu(\$settings['menu']['name']);\n"
            . "        if (is_wp_error(\$menuId)) {\n"
            . "            \$existingMenu = wp_get_nav_menu_object(\$settings['menu']['name']);\n"
            . "            \$menuId = \$existingMenu ? (int) \$existingMenu->term_id : 0;\n"
            . "        }\n"
            . "        if (\$menuId > 0) {\n"
            . "            \$existingItems = wp_get_nav_menu_items(\$menuId);\n"
            . "            \$itemsByObject = [];\n"
            . "            foreach (is_array(\$existingItems) ? \$existingItems : [] as \$existingItem) {\n"
            . "                if (isset(\$existingItem->object_id)) { \$itemsByObject[(int) \$existingItem->object_id] = (int) \$existingItem->ID; }\n"
            . "            }\n"
            . "            foreach (\$settings['menu']['items'] as \$position => \$slug) {\n"
            . "                \$page = get_page_by_path(\$slug, OBJECT, 'page');\n"
            . "                if (!(\$page instanceof WP_Post)) { continue; }\n"
            . "                wp_update_nav_menu_item(\$menuId, \$itemsByObject[(int) \$page->ID] ?? 0, [\n"
            . "                    'menu-item-object' => 'page',\n"
            . "                    'menu-item-object-id' => (int) \$page->ID,\n"
            . "                    'menu-item-type' => 'post_type',\n"
            . "                    'menu-item-status' => 'publish',\n"
            . "                    'menu-item-title' => \$page->post_title,\n"
            . "                    'menu-item-position' => \$position + 1,\n"
            . "                ]);\n"
            . "            }\n"
            . "            \$locations = get_theme_mod('nav_menu_locations', []);\n"
            . "            \$locations = is_array(\$locations) ? \$locations : [];\n"
            . "            \$locations[\$settings['menu']['location']] = \$menuId;\n"
            . "            set_theme_mod('nav_menu_locations', \$locations);\n"
            . "        }\n"
            . "    }\n"
            . "    \$key = '" . $transient . "' . get_current_blog_id();\n"
            . "    \$files = get_transient(\$key);\n"
            . "    \$uploads = wp_upload_dir();\n"
            . "    \$temporaryDirectory = is_array(\$uploads) && is_string(\$uploads['basedir'] ?? null) ? realpath(trailingslashit(\$uploads['basedir']) . 'theme-core-demo-import') : false;\n"
            . "    foreach (is_array(\$files) ? \$files : [] as \$file) {\n"
            . "        \$realFile = is_string(\$file) ? realpath(\$file) : false;\n"
            . "        if (\$realFile !== false && \$temporaryDirectory !== false && strpos(\$realFile, \$temporaryDirectory . DIRECTORY_SEPARATOR) === 0) { @unlink(\$realFile); }\n"
            . "    }\n"
            . "    delete_transient(\$key);\n"
            . "});\n";
    }
}
