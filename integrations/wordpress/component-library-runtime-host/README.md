# Theme Core Component Library Runtime Host

Optional WordPress host integration that initializes Theme Core v2 for an authenticated
WordPress administration request and publishes the already initialized Composition
Runtime to the Component Library Bridge.

## Configuration

Define the absolute path to the Theme Core v2 repository in wp-config.php:

\`\`\`php
define('THEME_CORE_ROOT', 'F:/web/theme-core_v2');
\`\`\`

The directory must contain vendor/autoload.php and config/theme-core.config.php.
Theme Core configuration remains the source of package paths and package selection.

## Installation

Install this directory as a separate WordPress plugin and activate it together with:

- Theme Core Component Library Bridge;
- Theme Component Library.

The host plugin initializes the runtime only on the Component Library admin page
for authenticated users with the read capability. It does not initialize Theme Core
on other admin pages or frontend requests. It does not execute the build pipeline and does not include
core/Bootstrap/application.php.

After the runtime and Component Library Catalog are initialized, the host dispatches
theme_core/composition_runtime_ready. The Bridge publishes the Catalog through
theme_core/component_library_catalog.

## Failure behavior

If THEME_CORE_ROOT is missing or runtime initialization fails, the plugin displays
a non-fatal administration notice. Detailed failures are written to the PHP error log.
The plugin does not modify WordPress content or theme files.


## Tests

Run the host publisher/Bridge contract suite from the Theme Core v2 repository root:

```powershell
$env:WP_TESTS_DIR = 'PATH/TO/wordpress-develop/tests/phpunit'
vendor/bin/phpunit -c integrations/wordpress/component-library-runtime-host/phpunit.xml.dist
```

This suite verifies that the published Composition Runtime reaches the Bridge and that
the Bridge exposes the Catalog through the public WordPress filter. It does not replace
the live WordPress smoke test against a real configuration package.
