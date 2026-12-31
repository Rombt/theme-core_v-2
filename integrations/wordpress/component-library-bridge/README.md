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

**Important:** the current repository's `core/Bootstrap/application.php` is a
build-oriented entry point, not a WordPress host bootstrap. It does not dispatch
the runtime-ready action. A WordPress host integration that creates the runtime
must call the action above. Until that publisher is connected to the actual
WordPress runtime owner, installing this bridge alone does not make the live
Catalog available.

## Installation

Install this directory as a separate WordPress plugin and activate it alongside
Theme Component Library. The host runtime integration must also dispatch the
runtime-ready action. No dependency on the Templix Development Content Sync
adapter is introduced.

## Tests

Set `WP_TESTS_DIR` to the WordPress core test suite directory and run:

```powershell
vendor/bin/phpunit -c integrations/wordpress/component-library-bridge/phpunit.xml.dist
```
