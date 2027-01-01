<?php

declare(strict_types=1);

namespace Tests\ThemeComponentLibrary;

use Rombt\ThemeComponentLibrary\Api\CorePreviewProvider;
use Rombt\ThemeComponentLibrary\Preview\PreviewController;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreview;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewRequest;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewResourceResult;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewResult;
use WP_REST_Request;
use WP_UnitTestCase;

final class PreviewControllerTest extends WP_UnitTestCase
{
    public function tear_down(): void
    {
        remove_all_filters(CorePreviewProvider::PREVIEW_FILTER);
        parent::tear_down();
    }

    public function testRegistersHtmlAndResourceRoutes(): void
    {
        (new PreviewController(new CorePreviewProvider()))->register();
        do_action('rest_api_init');

        $routes = rest_get_server()->get_routes();
        self::assertArrayHasKey('/theme-component-library/v1/preview/(?P<package_id>[a-zA-Z0-9._-]+)/(?P<library_id>[a-zA-Z0-9._-]+)/(?P<block_id>[a-zA-Z0-9._-]+)', $routes);
        self::assertArrayHasKey('/theme-component-library/v1/resource/(?P<package_id>[a-zA-Z0-9._-]+)/(?P<library_id>[a-zA-Z0-9._-]+)/(?P<block_id>[a-zA-Z0-9._-]+)', $routes);
        self::assertArrayHasKey('/theme-component-library/v1/theme-resource/(?P<package_id>[a-zA-Z0-9._-]+)/(?P<library_id>[a-zA-Z0-9._-]+)/(?P<block_id>[a-zA-Z0-9._-]+)', $routes);
    }



    public function testRenderFailureReturnsSafeHtmlResponse(): void
    {
        $preview = new class implements ComponentLibraryPreview {
            public function render(ComponentLibraryPreviewRequest $request): ComponentLibraryPreviewResult
            {
                throw new \\RuntimeException('Internal renderer failure details.');
            }

            public function readResource(
                ComponentLibraryPreviewRequest $request,
                string $resourceReference,
            ): ComponentLibraryPreviewResourceResult {
                return new ComponentLibraryPreviewResourceResult('', 'application/octet-stream');
            }

            public function readThemeResource(
                ComponentLibraryPreviewRequest $request,
                string $componentResourceId,
                string $resourcePath,
            ): ComponentLibraryPreviewResourceResult {
                return new ComponentLibraryPreviewResourceResult('', 'application/octet-stream');
            }
        };
        add_filter(CorePreviewProvider::PREVIEW_FILTER, static fn () => $preview);

        $request = new WP_REST_Request('GET');
        $request->set_param('package_id', 'fixture');
        $request->set_param('library_id', 'headers');
        $request->set_param('block_id', 'main');

        $response = (new PreviewController(new CorePreviewProvider()))->render($request);

        self::assertSame(500, $response->get_status());
        self::assertStringContainsString('This Block could not be previewed.', $response->get_data());
        self::assertStringNotContainsString('Internal renderer failure details.', $response->get_data());
    }
    public function testCssRelativeUrlsAreRewrittenToControlledResourceEndpoint(): void
    {
        $preview = new class implements ComponentLibraryPreview {
            public function render(ComponentLibraryPreviewRequest $request): ComponentLibraryPreviewResult
            {
                return new ComponentLibraryPreviewResult('');
            }

            public function readResource(
                ComponentLibraryPreviewRequest $request,
                string $resourceReference,
            ): ComponentLibraryPreviewResourceResult {
                return new ComponentLibraryPreviewResourceResult(
                    "body { background-image: url('logo.svg'); }",
                    'text/css; charset=UTF-8',
                );
            }

            public function readThemeResource(
                ComponentLibraryPreviewRequest $request,
                string $componentResourceId,
                string $resourcePath,
            ): ComponentLibraryPreviewResourceResult {
                return new ComponentLibraryPreviewResourceResult('', 'application/octet-stream');
            }
        };
        add_filter(CorePreviewProvider::PREVIEW_FILTER, static fn () => $preview);

        $request = new WP_REST_Request('GET');
        $request->set_param('package_id', 'fixture');
        $request->set_param('library_id', 'headers');
        $request->set_param('block_id', 'main');
        $request->set_param('resource', 'headers/main/style.css');

        $response = (new PreviewController(new CorePreviewProvider()))->resource($request);

        self::assertSame(200, $response->get_status());
        self::assertStringContainsString('/theme-component-library/v1/resource/', rawurldecode($response->get_data()));
        self::assertStringContainsString('logo.svg', $response->get_data());
        self::assertStringContainsString('_wpnonce=', $response->get_data());
    }

    public function testThemeResourceEndpointReturnsRawResource(): void
    {
        $preview = new class implements ComponentLibraryPreview {
            public function render(ComponentLibraryPreviewRequest $request): ComponentLibraryPreviewResult
            {
                return new ComponentLibraryPreviewResult('');
            }

            public function readResource(
                ComponentLibraryPreviewRequest $request,
                string $resourceReference,
            ): ComponentLibraryPreviewResourceResult {
                return new ComponentLibraryPreviewResourceResult('', 'application/octet-stream');
            }

            public function readThemeResource(
                ComponentLibraryPreviewRequest $request,
                string $componentResourceId,
                string $resourcePath,
            ): ComponentLibraryPreviewResourceResult {
                return new ComponentLibraryPreviewResourceResult('<svg/>', 'image/svg+xml');
            }
        };
        add_filter(CorePreviewProvider::PREVIEW_FILTER, static fn () => $preview);

        $request = new WP_REST_Request('GET');
        $request->set_param('package_id', 'fixture');
        $request->set_param('library_id', 'headers');
        $request->set_param('block_id', 'main');
        $request->set_param('component_resource', 'headers/main');
        $request->set_param('resource', 'images/logo.svg');

        $response = (new PreviewController(new CorePreviewProvider()))->themeResource($request);

        self::assertSame(200, $response->get_status());
        self::assertSame('<svg/>', $response->get_data());
        self::assertSame('image/svg+xml', $response->get_headers()['content-type']);
        self::assertSame('1', $response->get_headers()['x-tcl-raw-resource']);
    }

    public function testResourceEndpointReturnsRawResourceWithMimeType(): void
    {
        $preview = new class implements ComponentLibraryPreview {
            public function render(ComponentLibraryPreviewRequest $request): ComponentLibraryPreviewResult
            {
                return new ComponentLibraryPreviewResult('');
            }

            public function readResource(
                ComponentLibraryPreviewRequest $request,
                string $resourceReference,
            ): ComponentLibraryPreviewResourceResult {
                return new ComponentLibraryPreviewResourceResult('body{}', 'text/css; charset=UTF-8');
            }

            public function readThemeResource(
                ComponentLibraryPreviewRequest $request,
                string $componentResourceId,
                string $resourcePath,
            ): ComponentLibraryPreviewResourceResult {
                return new ComponentLibraryPreviewResourceResult('body{}', 'text/css; charset=UTF-8');
            }
        };
        add_filter(CorePreviewProvider::PREVIEW_FILTER, static fn () => $preview);

        $request = new WP_REST_Request('GET');
        $request->set_param('package_id', 'fixture');
        $request->set_param('library_id', 'headers');
        $request->set_param('block_id', 'main');
        $request->set_param('resource', 'headers/main/style.css');

        $response = (new PreviewController(new CorePreviewProvider()))->resource($request);

        self::assertSame(200, $response->get_status());
        self::assertSame('body{}', $response->get_data());
        self::assertSame('text/css; charset=UTF-8', $response->get_headers()['content-type']);
        self::assertSame('1', $response->get_headers()['x-tcl-raw-resource']);
    }
}
