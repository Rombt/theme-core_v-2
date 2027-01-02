# Theme Component Library — WordPress plugin

A single optional WordPress plugin that packages three internally separated components:

- **Runtime Host** initializes Theme Core v2 for the Component Library admin request.
- **Bridge** publishes the already initialized ComponentLibraryCatalog through the WordPress filter contract.
- **Catalog/Admin** provides the read-only administration interface.

## Configuration

The plugin reads its configuration from the config.php file in this directory. The default value resolves the Theme Core v2 repository root when the plugin remains in its repository location:

~~~php
return [
    'theme_core_root' => dirname(__DIR__, 3),
];
~~~

If the plugin is copied to a separate WordPress wp-content/plugins directory, change theme_core_root to the absolute path of the Theme Core v2 repository. The configured directory must contain vendor/autoload.php and config/theme-core.config.php. Theme Core configuration remains the source of package paths and package selection.

No setting in wp-config.php is required.

## Installation

1. Copy this directory to wp-content/plugins/theme-component-library/.
2. Configure theme_core_root in the plugin's config.php if the plugin is outside the Theme Core v2 repository.
3. Activate Theme Component Library in WordPress.
4. Open Component Library in the WordPress administration menu.

No companion Runtime Host or Bridge plugins are required. Their responsibilities are implemented as internal components of this plugin and retain separate classes and contracts.

## Runtime lifecycle and API

On the Component Library admin request, for an authenticated user with the read capability, the Runtime Host loads the Core Composer autoloader, creates the Composition Runtime through the shared CompositionRuntimeFactory, registers ComponentLibraryCatalog through ComponentLibraryCatalogRuntimeRegistrar, and dispatches theme_core/composition_runtime_ready.

The internal Bridge receives the existing runtime and publishes the Catalog through theme_core/component_library_catalog. The Catalog consumer reads only the public Core API. The plugin does not include core/Bootstrap/application.php, execute the build pipeline, or inspect package files itself.

The action and filter names and their semantics remain unchanged. The Bridge does not depend on the Templix Development Content Sync adapter.

## Catalog behavior

- Libraries are identified by the composite package-id/library-id.
- The catalog has one tab for each library readiness status: experimental, in_progress, ready, and deprecated. Each tab lists only libraries with that status and displays the matching library count; the Ready tab is selected by default.
- Categories and blocks can be browsed in every library status. Non-ready libraries display a warning that their contents are for development and preview only and are not available for use.
- All declared categories remain visible, including empty categories.
- The block status filter defaults to ready for Ready libraries and to all non-deprecated blocks for libraries in other statuses. The filter supports ready, experimental, in_progress, deprecated, and all non-deprecated statuses.
- Search matches block names and descriptions.
- Variant status is displayed as metadata only; Variant status filtering remains deferred.

## Safety and failure behavior

- Runtime initialization occurs only on the Component Library admin request, not on other admin pages or frontend requests.
- The plugin uses the WordPress read capability. Preview blocks SQL mutations through WordPress `$wpdb` while executing Classic PHP Resources, Node Function Resources, and registered dynamic Block callbacks. The rest of the WordPress rendering pipeline is not covered by the guard; WordPress may update its two internal global-styles transient options (`_transient_wp_styles_for_blocks` and `_transient_timeout_wp_styles_for_blocks`). This narrow cache exception does not permit arbitrary content or option writes. The guard is not a PHP sandbox and does not block filesystem operations, external API calls, or other database access paths.
- No REST routes or state-changing actions are registered.
- Missing configuration, Core API, or Catalog results in a non-fatal admin notice; detailed runtime failures are written to the PHP error log.
- Deactivating or omitting this plugin does not affect normal theme rendering.

## Tests

Run the consolidated WordPress integration suite from the Theme Core v2 repository root:

~~~powershell
$env:WP_TESTS_DIR = 'PATH/TO/wordpress-develop/tests/phpunit'
vendor/bin/phpunit -c integrations/wordpress/theme-component-library/phpunit.xml.dist --display-errors --display-warnings
~~~

The suite includes the Catalog, Bridge, and Runtime Publisher tests. Live WordPress installation and end-to-end verification against a real configuration package remain separate acceptance checks.
