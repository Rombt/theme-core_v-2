# Theme Core Component Library Bridge

Optional WordPress integration that exposes an already initialized Theme Core v2
Component Library Catalog to the Theme Component Library plugin.

## Responsibility boundary

- The host that owns the Core Composition Runtime remains responsible for its lifecycle.
- This bridge receives the runtime; it does not bootstrap Theme Core, load packages,
  inspect package files, or create another runtime.
- The bridge is independent of
  `integrations/wordpress/adapter/templix-development-content-sync.php`.
- The Theme Component Library plugin remains the read-only consumer.

## Runtime hand-off contract

The WordPress host publisher is provided by the separate plugin in
`integrations/wordpress/component-library-runtime-host/`. Configure `THEME_CORE_ROOT`
in `wp-config.php` and activate the Runtime Host alongside this Bridge and the
Theme Component Library consumer. The host dispatches the following action after
the Composition Runtime has been assembled and the `ComponentLibraryCatalog`
instance has been registered in its service composer:

```php
do_action(
    'theme_core/composition_runtime_ready',
    $compositionRuntime,
);
```

The bridge listens to that action, obtains the Catalog from
`$compositionRuntime->services()->get(ComponentLibraryCatalog::class)`, and
publishes it through the existing filter
`theme_core/component_library_catalog`.

The bridge preserves an already supplied valid Catalog in the filter chain.
Invalid runtime objects, unavailable Core interfaces, missing services, and
invalid service values are treated as an unavailable Catalog; they do not cause
a fatal error.

**Important:** `core/Bootstrap/application.php` remains a build-oriented entry point and must not be included from a WordPress request. The separate Runtime Host plugin uses the shared Composition Runtime factory, registers the Catalog, and dispatches the action above without running the build pipeline. Configure `THEME_CORE_ROOT` in `wp-config.php`. Installing this Bridge alone does not initialize Theme Core.

## Installation

Install this directory as a separate WordPress plugin and activate it alongside
Theme Component Library and Theme Core Component Library Runtime Host. Configure
`THEME_CORE_ROOT` in `wp-config.php`. No dependency on the Templix Development
Content Sync adapter is introduced.

## Tests

Set `WP_TESTS_DIR` to the WordPress core test suite directory and run:

```powershell
vendor/bin/phpunit -c integrations/wordpress/component-library-bridge/phpunit.xml.dist
```
