# Theme Component Library — WordPress plugin

Standalone, optional WordPress administration plugin for browsing Component Libraries registered by Theme Core v2.

## Installation

1. Copy this directory to `wp-content/plugins/theme-component-library/`.
2. Activate **Theme Component Library** in WordPress.
3. Open **Component Library** in the WordPress administration menu.

The plugin does not modify site content, theme files, configuration packages, or build output. It registers an administration page only and uses the WordPress `read` capability. It does not expose REST routes or write operations.

## Theme Core v2 API integration

The plugin consumes the public `Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryCatalog` interface. The Core autoloader must already be available in the WordPress process.

The separate Theme Core Component Library Runtime Host plugin owns initialization of the WordPress-request Composition Runtime and publishes it through the Component Library Bridge. Configure `THEME_CORE_ROOT` in `wp-config.php` and activate Runtime Host, Bridge, and this consumer plugin together. The host dispatches the runtime-ready action; the Bridge exposes the read-only catalog through this WordPress filter:

```php
add_filter(
    'theme_core/component_library_catalog',
    static fn ($catalog) => $catalog ?? $initializedCatalog,
);
```

The filter must return an instance of `ComponentLibraryCatalog` or leave the value unchanged. The plugin never loads package files, resolves package paths, or bootstraps Theme Core itself. If the interface or a compatible catalog provider is unavailable, the administration page displays a non-fatal notice and the site continues to operate normally.

**Integration boundary:** this plugin never creates a Core runtime or infers package locations. Runtime Host uses the shared Core runtime factory without executing the theme build; Bridge only extracts and publishes the Catalog. The host plugin is required for live package data.

## Catalog behavior

- Libraries are identified by the composite `package-id/library-id`.
- All registered libraries and their explicit statuses are listed.
- Browsing a library is enabled only when its status is `ready`.
- All declared categories remain visible, including categories with no matching blocks.
- Blocks default to `ready`; the status selector supports `experimental`, `in_progress`, `deprecated`, and all non-deprecated statuses.
- Variant names and descriptions are displayed. A supplied variant status is shown as metadata only; it is not used for filtering or readiness decisions.
- Search matches block names and descriptions.

The catalog is read-only. Filtering and navigation use GET requests; no nonce is required because no state-changing operation or endpoint exists. Any future state-changing action must add a dedicated capability check, nonce verification, input validation, and output escaping.

## Tests

Run from the Theme Core v2 repository root after setting `WP_TESTS_DIR`:

```powershell
$env:WP_TESTS_DIR = 'PATH/TO/wordpress-develop/tests/phpunit'
vendor/bin/phpunit -c integrations/wordpress/theme-component-library/phpunit.xml.dist --display-errors --display-warnings
```
