# Theme Core v2 Configuration Package — Classic Basic

This is a working Classic WordPress theme configuration package for Theme Core v2. It is not a standalone WordPress theme: Theme Core v2 materializes the WordPress theme files from the declarations and Resources in this package.

The package is intentionally based on the visible starter experience of Temforge's `classic-basic` template. The standalone `classic-basic` template is not modified.

## What is included

- `nodes.php`: atomic Site Logo and Primary Navigation nodes, plus the `page-content` Node with `title` and `content` Inputs.
- `compositions.php`: the `index`, `page-index`, `header`, and `footer` Compositions. The index template contains the page-content Node and uses Theme Core's Classic `get_header()` / `get_footer()` rendering semantics.
- `page-composition-assignments.php`: assigns the `home` and `about` objects from `tc2-demo-content` to the `page-index` Composition.
- `content-composition-mappings.php`: maps the page `title` and `content` fields to the corresponding Inputs of the `page-content` Node.
- `functions.php` and `resources/functions/`: the complete Classic Basic helper set (including the SVG sprite helper) plus WordPress theme setup.
- `assets.php`: ready CSS, JavaScript, fonts, raster images, and SVG sprite declarations, including Function Requirements for enqueueing CSS/JS.
- `resources/components/index/`: the page Resource and its own SCSS/JavaScript source files. The frontend source belongs to this Resource; it is not placed in a global `classic/` or `block/` source directory.
- `resources/components/header/`, `footer/`, `site_logo_01/`, and `primary_navigation_01/`: Classic representations used by the composition tree.
- `design-system.php`: intentionally empty. Design System is not part of this implementation step.
- `integrations.php`: empty; no external integration is assumed.

## Composition Resource slots

A child declared in a Composition with `slot = N` is materialized at the `@slot_N` marker in that Composition's Resource. Every slot used by a child must have exactly one matching marker in the immediate parent's Resource. A missing marker or a repeated marker is an ERROR in both strict and soft build modes.

The `index` Composition assigns `page-content` to slot `5`; therefore `resources/components/index/classic.php` places `@slot_5` inside `<main>`. The header and footer Compositions similarly use their declared slot markers.

The integration regression test `tests/Integration/Artifacts/CompositionResourceSlotContractTest.php` checks that every child slot declared by the `tc2-test` Compositions has exactly one corresponding Resource marker.

## Content Configuration Package

The sample Content Configuration Package is located at `config/content/tc2-demo-content`. The project-level `content.packages_path` setting points to `config/content`.

Both Demo Content pages deliberately reuse the `page-index` Composition. The Mapping resolver therefore resolves each object independently against the same Composition tree, with its own field values. The `about` object supplies its title through `page-content.title` and its complete HTML document fragment through `page-content.content`; that HTML contains the page text and an image reference to `resources/images/about-illustration.svg` in the Content Configuration Package. The image remains part of the formatted HTML and is not a separate Content Model field. This is a build-time architecture/mapping example; it does not import or create pages or media in a running WordPress installation.

## Build workflow

The build has two distinct stages because Theme Core v2 consumes ready Assets and does not compile SCSS or bundle JavaScript.

1. Create this package outside an existing Temforge project, then move it into the Theme Core v2 package directory.
2. From the package directory, install the package-local frontend dependency and build the Resource Assets:

   ```powershell
   npm install
   temforge build
   ```

   Temforge compiles the index Resource's SCSS to `resources/assets/style/index/classic/main-style.css` and bundles its JavaScript to `resources/assets/script/index/classic/main-scripts.js`.
3. Configure the Theme Core v2 project to use this package and its `resources/` directory.
4. Run the Theme Core v2 build from the Theme Core project root:

   ```powershell
   php bin/console.php
   ```

The Theme Core v2 output includes the standard Classic theme artifacts (`style.css`, `index.php`, `header.php`, `footer.php`, `functions.php`) and the declared Assets. Run the Temforge build before the Theme Core build; the CSS/JS output files are generated, not checked into the starter package. If the Theme Core diagnostic build is run before Temforge has generated them, the missing CSS/JS files are reported as Asset warnings; these warnings do not indicate missing Content Data or Composition configuration.

## Resource and Asset paths

Component representations use `resources/components/<resource-id>/classic.php`. The index Resource owns its frontend source under `resources/components/index/src/`.

Ready Assets use Theme Core's architecture-aware path model:

```text
resources/assets/<asset-resource-path>/classic/<file>
```

`assets.php` declares each Asset's exact source and destination. CSS and JavaScript are generated by Temforge into the paths referenced by those declarations. Fonts, images, and the SVG sprite are included as ready package Assets.

## Create the package

```powershell
temforge create --name "My Theme" --template tc2-conf-package --destination C:\work\my-theme-package --author "Theme Author"
```

`create` copies the package template; it does not run npm installation or either build stage. Do not place the new package inside an already configured Temforge project before running `create`.

## Theme Core v2 reference

For the complete application configuration, package domains, Nodes, Compositions, Rendering values, resource conventions, Assets, Functions, build modes, and current implementation limits, see the repository-wide [Theme Core v2 Usage Guide](../../../_info/USAGE-GUIDE.md).
