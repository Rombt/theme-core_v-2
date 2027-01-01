<?php

declare(strict_types=1);

namespace Rombt\ThemeComponentLibrary\Preview;

use Rombt\ThemeComponentLibrary\Admin\AdminMenu;
use Rombt\ThemeComponentLibrary\Api\CorePreviewProvider;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewException;
use Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreviewRequest;
use WP_REST_Request;
use WP_REST_Response;

final readonly class PreviewController
{
    public const REST_NAMESPACE = 'theme-component-library/v1';
    public const RUNTIME_BOOT_ACTION = 'theme_component_library/preview_authorized';
    public const REST_ROUTE = '/preview/(?P<package_id>[a-zA-Z0-9._-]+)/(?P<library_id>[a-zA-Z0-9._-]+)/(?P<block_id>[a-zA-Z0-9._-]+)';

    public function __construct(private CorePreviewProvider $provider)
    {
    }

    public function register(): void
    {
        add_filter('rest_pre_serve_request', [$this, 'serveHtml'], 10, 4);
        add_action('rest_api_init', function (): void {
            register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE, [
                'methods' => 'GET',
                'permission_callback' => [$this, 'authorize'],
                'callback' => [$this, 'render'],
            ]);
            register_rest_route(
                self::REST_NAMESPACE,
                '/resource/(?P<package_id>[a-zA-Z0-9._-]+)/(?P<library_id>[a-zA-Z0-9._-]+)/(?P<block_id>[a-zA-Z0-9._-]+)',
                [
                    'methods' => 'GET',
                    'permission_callback' => [$this, 'authorize'],
                    'callback' => [$this, 'resource'],
                    'args' => ['resource' => ['required' => true, 'type' => 'string']],
                ],
            );
            register_rest_route(
                self::REST_NAMESPACE,
                '/theme-resource/(?P<package_id>[a-zA-Z0-9._-]+)/(?P<library_id>[a-zA-Z0-9._-]+)/(?P<block_id>[a-zA-Z0-9._-]+)',
                [
                    'methods' => 'GET',
                    'permission_callback' => [$this, 'authorize'],
                    'callback' => [$this, 'themeResource'],
                    'args' => [
                        'component_resource' => ['required' => true, 'type' => 'string'],
                        'resource' => ['required' => true, 'type' => 'string'],
                    ],
                ],
            );
        });
    }


    public function authorize(): bool
    {
        if (!current_user_can(AdminMenu::CAPABILITY)) {
            return false;
        }

        do_action(self::RUNTIME_BOOT_ACTION);

        return true;
    }

    public function render(WP_REST_Request $request): WP_REST_Response
    {
        $preview = $this->provider->preview();
        if ($preview === null) {
            return $this->htmlResponse($this->errorDocument(
                __('Preview is not available because the Core Preview API is not registered.', 'theme-component-library'),
            ), 503);
        }

        try {
            $result = (new PreviewReadOnlyGuard())->run(
                static fn () => $preview->render(new ComponentLibraryPreviewRequest(
                    (string) $request->get_param('package_id'),
                    (string) $request->get_param('library_id'),
                    (string) $request->get_param('block_id'),
                )),
            );

            return $this->htmlResponse($result->html);
        } catch (ComponentLibraryPreviewException $exception) {
            $this->logExceptionChain('Theme Component Library Preview request failed', $exception);
            return $this->htmlResponse($this->errorDocument(
                __('This Block could not be previewed. Check the PHP error log for details.', 'theme-component-library'),
            ), 500);
        } catch (\Throwable $exception) {
            $this->logExceptionChain('Theme Component Library Preview failed', $exception);
            return $this->htmlResponse($this->errorDocument(
                __('This Block could not be previewed.', 'theme-component-library'),
            ), 500);
        }
    }

    public function resource(WP_REST_Request $request): WP_REST_Response
    {
        $preview = $this->provider->preview();
        if ($preview === null) {
            return new WP_REST_Response(['message' => 'Preview API unavailable.'], 503);
        }

        try {
            $previewRequest = new ComponentLibraryPreviewRequest(
                (string) $request->get_param('package_id'),
                (string) $request->get_param('library_id'),
                (string) $request->get_param('block_id'),
            );
            $resourceReference = (string) $request->get_param('resource');
            $resource = $preview->readResource($previewRequest, $resourceReference);
            $resourceContent = $resource->content;
            if (str_starts_with(strtolower($resource->mimeType), 'text/css')) {
                $resourceContent = $this->rewriteCssUrls($resourceContent, $preview, $previewRequest, $resourceReference);
            }

            return new WP_REST_Response($resourceContent, 200, [
                'content-type' => $resource->mimeType,
                'cache-control' => 'no-store, private',
                'x-content-type-options' => 'nosniff',
                'x-tcl-raw-resource' => '1',
            ]);
        } catch (\Throwable $exception) {
            error_log('Theme Component Library Preview resource failed: ' . $exception->getMessage());
            return new WP_REST_Response(['message' => 'Preview resource unavailable.'], 404);
        }
    }


    public function themeResource(WP_REST_Request $request): WP_REST_Response
    {
        $preview = $this->provider->preview();
        if ($preview === null) {
            return new WP_REST_Response(['message' => 'Preview API unavailable.'], 503);
        }

        try {
            $previewRequest = new ComponentLibraryPreviewRequest(
                (string) $request->get_param('package_id'),
                (string) $request->get_param('library_id'),
                (string) $request->get_param('block_id'),
            );
            $componentResourceId = (string) $request->get_param('component_resource');
            $resourceReference = (string) $request->get_param('resource');
            $resource = (new PreviewReadOnlyGuard())->run(
                static fn () => $preview->readThemeResource($previewRequest, $componentResourceId, $resourceReference),
            );
            $resourceContent = $resource->content;
            if (str_starts_with(strtolower($resource->mimeType), 'text/css')) {
                $resourceContent = $this->rewriteCssUrls(
                    $resourceContent,
                    $preview,
                    $previewRequest,
                    $resourceReference,
                    $componentResourceId,
                );
            }

            return new WP_REST_Response($resourceContent, 200, [
                'content-type' => $resource->mimeType,
                'cache-control' => 'no-store, private',
                'x-content-type-options' => 'nosniff',
                'x-tcl-raw-resource' => '1',
            ]);
        } catch (\Throwable $exception) {
            error_log('Theme Component Library Theme Resource failed: ' . $exception->getMessage());
            return new WP_REST_Response(['message' => 'Preview resource unavailable.'], 404);
        }
    }

    private function rewriteCssUrls(
        string $css,
        \Rombt\ThemeCore\ComponentLibrary\ComponentLibraryPreview $preview,
        ComponentLibraryPreviewRequest $request,
        string $baseReference,
        ?string $componentResourceId = null,
    ): string {
        $rewritten = preg_replace_callback(
            '~url\(\s*(["\']?)(.*?)\1\s*\)~i',
            function (array $matches) use ($preview, $request, $baseReference, $componentResourceId): string {
                $value = trim($matches[2]);
                if (
                    $value === ''
                    || str_starts_with($value, '#')
                    || str_starts_with($value, '/')
                    || preg_match('~^(?:data:|https?:|//)~i', $value) === 1
                ) {
                    return $matches[0];
                }

                $reference = $this->resolveRelativeResource($baseReference, $value);
                if ($reference === null) {
                    return $matches[0];
                }

                try {
                    if ($componentResourceId === null) {
                        $preview->readResource($request, $reference);
                    }
                } catch (\Throwable) {
                    return $matches[0];
                }

                $query = [
                    'resource' => $reference,
                    '_wpnonce' => wp_create_nonce('wp_rest'),
                ];
                $route = $componentResourceId === null ? '/resource/' : '/theme-resource/';
                if ($componentResourceId !== null) {
                    $query['component_resource'] = $componentResourceId;
                }
                $url = add_query_arg(
                    $query,
                    rest_url(
                        self::REST_NAMESPACE
                        . $route . rawurlencode($request->packageId)
                        . '/' . rawurlencode($request->libraryId)
                        . '/' . rawurlencode($request->blockId)
                    ),
                );

                return 'url("' . esc_url_raw($url) . '")';
            },
            $css,
        );

        return is_string($rewritten) ? $rewritten : $css;
    }

    private function resolveRelativeResource(string $baseReference, string $relativePath): ?string
    {
        if (str_contains($relativePath, '\\')) {
            return null;
        }

        $path = parse_url($relativePath, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }

        $base = dirname($baseReference);
        $segments = $base === '.' ? [] : explode('/', $base);
        foreach (explode('/', rawurldecode($path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($segments === []) {
                    return null;
                }
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }

        if ($segments === []) {
            return null;
        }

        try {
            return \Rombt\ThemeCore\ComponentLibrary\ResourceReference::fromString(implode('/', $segments))->value;
        } catch (\Throwable) {
            return null;
        }
    }

    public function serveHtml(bool $served, mixed $result, mixed $request, mixed $server): bool
    {
        if (!$result instanceof WP_REST_Response) {
            return $served;
        }

        $headers = $result->get_headers();
        $contentType = $headers['content-type'] ?? '';
        $isRawResource = ($headers['x-tcl-raw-resource'] ?? '') === '1';
        if (!$isRawResource && (!is_string($contentType) || !str_starts_with(strtolower($contentType), 'text/html'))) {
            return $served;
        }

        status_header($result->get_status());
        foreach ($headers as $name => $value) {
            if ($name !== 'x-tcl-raw-resource') {
                header($name . ': ' . $value);
            }
        }
        echo (string) $result->get_data();

        return true;
    }

    /**
     * Log the complete exception chain so wrapped Core/renderer failures retain
     * their original message and source location in the PHP error log.
     */
    private function logExceptionChain(string $context, \\Throwable $exception): void
    {
        $depth = 0;
        do {
            error_log(sprintf(
                '%s [cause %d]: %s in %s:%d',
                $context,
                $depth,
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine(),
            ));
            $exception = $exception->getPrevious();
            $depth++;
        } while ($exception !== null);
    }
    private function htmlResponse(string $html, int $status = 200): WP_REST_Response
    {
        return new WP_REST_Response($html, $status, [
            'content-type' => 'text/html; charset=UTF-8',
            'cache-control' => 'no-store, private',
            'x-content-type-options' => 'nosniff',
            'content-security-policy' => "default-src 'self' data: blob:; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data:; frame-ancestors 'self'",
        ]);
    }

    private function errorDocument(string $message): string
    {
        return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="font:14px/1.5 sans-serif;padding:24px;color:#50575e">'
            . '<p>' . esc_html($message) . '</p></body></html>';
    }
}
