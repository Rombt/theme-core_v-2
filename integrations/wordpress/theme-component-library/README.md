# Theme Component Library — WordPress plugin

Standalone, optional WordPress administration plugin for browsing Component Libraries registered by Theme Core v2.

## Installation

1. Copy this directory to `wp-content/plugins/theme-component-library/`.
2. Activate **Theme Component Library** in WordPress.
3. Open **Component Library** in the WordPress administration menu.

The plugin does not modify site content, theme files, configuration packages, or build output. It registers an administration page only and uses the WordPress `read` capability. It does not expose REST routes or write operations.

## Theme Core v2 API integration

The plugin consumes the public `Rombt\\ThemeCore\\ComponentLibrary\\ComponentLibraryCatalog` interface. The Core autoloader must already be available in the WordPress process.

The host integration that owns the initialized Core runtime must expose its read-only catalog through this WordPress filter:

```php
add_filter(
    'theme_core/component_library_catalog',
    static fn ($catalog) => $catalog ?? $initializedCatalog,
);
```

The filter must return an instance of `ComponentLibraryCatalog` or leave the value unchanged. The plugin never loads package files, resolves package paths, or bootstraps Theme Core itself. If the interface or a compatible catalog provider is unavailable, the administration page displays a non-fatal notice and the site continues to operate normally.

**Integration boundary:** the current Theme Core v2 runtime exposes the catalog through its Composition service container. A WordPress host bridge must connect that runtime instance to the filter above. The plugin intentionally does not create a second Core runtime or infer package locations. This bridge is a separate host-integration responsibility and must be supplied before the catalog can display live package data in a deployed WordPress site.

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
