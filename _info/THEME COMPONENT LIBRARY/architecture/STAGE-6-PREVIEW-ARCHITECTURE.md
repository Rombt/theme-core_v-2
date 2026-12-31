> **Статус документа:** историческая запись архитектурного исследования. Его предварительные предложения о Content Context, WordPress Site Data adapter и обязательной диагностике недостатка данных заменены согласованными решениями в [Stage 6 — Preview MVP: согласованная архитектура](STAGE-6-PREVIEW-MVP-DECISIONS.md). При реализации нормативным источником является новый документ; результаты исследования существующих механизмов Core в этом файле сохраняют справочную ценность.

# Stage 6 — Preview architecture and public API investigation

**Status:** architecture investigation completed; implementation not started.  
**Branch:** `architecture/theme-component-library`

## 1. Purpose and scope

This document records the investigation of the existing Theme Core v2 rendering and content-data mechanisms before implementing Component Library Preview.

The objective is to avoid treating build-time artifact generation as a runtime renderer and to define the boundaries of a future public Preview API. This is an architectural baseline, not a claim that Preview is implemented.

## 2. Findings from the current Core implementation

### 2.1 The existing template renderer is a build-time artifact renderer

The current rendering chain is:

1. Theme Components are built from the selected Theme Configuration Package.
2. `ThemeComponentResourcePreparer` resolves file-backed Node, Composition and Asset resources against the configured `theme.resource_package`.
3. The Theme IR pipeline builds template trees from Nodes and Compositions.
4. `ClassicTemplateArtifactGenerator` and `BlockTemplateArtifactGenerator` call their template tree renderers.
5. The renderers materialize resource contents and slot children into generated template artifact strings.
6. Artifacts are written to the theme build output.

The names `ClassicTemplateTreeRenderer` and `BlockTemplateTreeRenderer` therefore do not describe an API that renders a Block to a live HTTP response. They materialize theme template artifacts. Classic materialization may emit PHP calls such as `get_header()`; Block materialization emits block-template markup. Neither path executes a selected Block as an isolated Preview response.

**Consequence:** Preview must not call the existing artifact generator and present its output as rendered HTML. It must reuse the established component definitions, resource-resolution rules and rendering semantics through a dedicated runtime-capable layer.

### 2.2 Nodes and Compositions are definitions, not an existing standalone Preview endpoint

A Node carries its type, optional Resource, Rendering, inputs and metadata. A Composition carries its type, optional Resource, Rendering and a tree of CompositionNode instances. CompositionNode distinguishes Node and Composition references and carries slot and override information.

The template pipeline converts these definitions into a Theme IR Template tree. The tree materializers resolve resources and recursively materialize child nodes into the parent Resource's declared slots. This is the closest existing implementation of structural composition behavior, but it produces build artifacts and relies on build-time package/resource context.

### 2.3 Existing Content Data mapping resolves inputs but does not fetch WordPress site content

`ContentCompositionMappingResolver` accepts a Core `ContentConfigurationPackage`, page-composition assignments and content-composition mappings. It resolves a Content Object into typed `ResolvedNodeInput` values and reports missing or incompatible mappings.

`ContentObject` is an immutable Core data object. `DemoContentLoader` loads package-local demo-content PHP files; it is explicitly unsuitable for the agreed Preview data source and must not be used.

The existing `ContentDataPlatformProviderInterface` validates platform mappings and resolves a Composition template name. `WordPressPlatformProvider` implements those operations, but it does not retrieve a WordPress Page or its fields as a Content Object for Preview.

**Consequence:** a WordPress Site Data adapter is required. It must translate read-only WordPress content into the existing Core content model without introducing WordPress dependencies into Core.

### 2.4 Current Composition Runtime does not expose rendering

`CompositionRuntimeInterface` currently exposes only `services()` and `packageRegistry()`. It has no render operation, Preview context or public access to a standalone Block renderer.

The WordPress Component Library plugin currently boots this runtime and publishes the ComponentLibraryCatalog through the existing filter. It does not have a supported Core rendering API to call.

### 2.5 Component Library resources are separate from theme build resources

The Component Library contract deliberately resolves library resources relative to the library root. They do not participate in the normal theme build and are not resolved through `theme.resource_package`.

This distinction must remain. Preview needs a dedicated, validated library-resource resolver. It must not silently treat library files as ordinary theme build resources or copy them into the package resource tree.

## 3. Architectural direction

The following is the recommended design direction for Stage 6. It is a proposal to guide implementation; the public API is not yet implemented or frozen.

### 3.1 Core Preview application service

Introduce a dedicated Core Preview service, separate from the existing artifact-generation pipeline. Its responsibility is to resolve a requested library Block, validate its implementation references, build an isolated render context, and return a structured result.

The service should accept a stable Block identity containing at least:

- Theme Configuration Package ID;
- Component Library ID;
- Block ID.

A bare Block ID is insufficient because IDs are scoped to a library and package.

The request should also carry a typed, read-only content context supplied by the platform integration. Core must not query WordPress globals or the WordPress database directly.

The response should distinguish successful rendering from expected Preview failures. It should expose rendered content, required resource references and structured diagnostics without exposing internal package filesystem paths.

### 3.2 Reuse the established composition semantics

Where a Block references a Node or Composition, Preview should resolve those definitions from the selected package's already loaded Core model and reuse the existing Theme IR tree-building and slot materialization semantics where they are applicable.

The implementation must not create a second, Preview-only definition of Node, Composition, slots or Rendering behavior.

However, the current template artifact materializers are coupled to build output and resource-package assumptions. They should not be exposed directly as the public Preview API. Shared lower-level logic may be extracted behind reusable contracts if tests demonstrate that the extraction preserves build behavior.

### 3.3 Library implementation resources

The library's own implementation resources must be resolved against the registered library root using the same containment and symlink-escape protections already required by the Component Library registration process.

The Preview resource contract must support the real resource types needed by a Block implementation (markup/template source, styles, scripts, images, SVG and fonts) and produce browser-usable URLs or controlled resource responses. Raw absolute filesystem paths must never be returned to the browser.

Resource loading must be scoped to the requested Block/library and must not permit path traversal or cross-library access.

### 3.4 WordPress Site Data adapter

Add a WordPress-side adapter in the optional plugin. It should:

- retrieve only the site content required by the requested Block/Composition;
- use read-only WordPress APIs;
- map WordPress content to the Core content-data contract;
- return an explicit missing/insufficient-data result when required fields or objects are unavailable;
- never call `DemoContentLoader` or invent fallback values;
- avoid writes to posts, metadata, options or other production state.

Core receives the normalized content context, not WordPress objects or globals.

### 3.5 WordPress Preview endpoint and iframe

The plugin should expose a narrowly scoped, read-only Preview endpoint. It should validate the requested package/library/block identity, capability and request integrity, obtain Site Data, call the Core Preview API, and return a structured response.

Each Block Preview should be hosted in its own iframe. The iframe is a presentation and isolation boundary, not a substitute for endpoint authorization or safe resource handling. Sandbox permissions, origin strategy, message validation and CSP must be designed and tested explicitly.

Preview must not register mutation endpoints or execute arbitrary package PHP supplied by a request. Any PHP/template execution model required by Classic implementations needs a constrained server-side execution design and must be reviewed separately; it must not be implemented as unrestricted `include` of a library path.

### 3.6 Diagnostics

Core should return structured diagnostic codes and context for conditions such as:

- unknown package/library/Block identity;
- Block has no supported implementation reference;
- missing Node or Composition;
- invalid or unresolved resource;
- missing required Site Data;
- incompatible or unresolved Node Input;
- unsupported rendering mode;
- render/materialization failure.

The plugin should translate these into concise user-facing messages. Diagnostics must not expose absolute paths, secrets or raw internal exception details to the browser.

## 4. Important implementation decision: Classic and Block architecture

The two existing architectures have materially different output semantics:

- **Classic** resources can contain PHP and may rely on WordPress template functions and execution context.
- **Block** resources are materialized as block-template markup and may reference registered WordPress blocks and template parts.

A Preview implementation cannot safely assume that both are ordinary static HTML fragments. Before implementation, the Core API must define the supported Preview capability for each architecture and how server-side behavior is executed.

The first implementation should reuse supported Node/Composition definitions and their existing rendering semantics. Unsupported cases must return an explicit diagnostic rather than silently approximating the output.

## 5. Proposed API boundary (not yet frozen)

The public surface should be a dedicated contract rather than adding rendering methods to `CompositionRuntimeInterface` without a clear lifecycle model.

Recommended conceptual operations:

- `PreviewRendererInterface::render(PreviewRequest): PreviewResult`
- `PreviewRequest`: package/library/Block identity plus an immutable content context and Preview options.
- `PreviewResult`: status, rendered representation, resource manifest and structured diagnostics.
- `PreviewDiagnostic`: stable code, safe message, severity and non-sensitive context.
- `PreviewResource`: logical resource identity, media type and controlled delivery reference.

Names and exact namespaces are provisional. The exact DTO fields, service registration, resource delivery and runtime lifecycle must be finalized alongside implementation tests. The API must not expose internal filesystem paths or WordPress-specific types.

## 6. Implementation sequence

1. Define and test the Core Preview request/result/diagnostic/resource contracts.
2. Implement package/library/Block resolution and safe library resource resolution.
3. Implement architecture-aware Node/Composition materialization using shared Core semantics.
4. Define and implement the immutable Site Data contract and WordPress adapter.
5. Implement the plugin endpoint, authorization and iframe resource delivery.
6. Add the Catalog UI and per-Block iframe presentation.
7. Add Core, plugin, security, read-only and Lusoria end-to-end tests.

## 7. Open questions that must be closed during implementation

- Which exact Block descriptor combinations are Preview-capable: Node only, Composition only, or both?
- How does a Block with only library-local implementation resources declare the entry resource and its rendering architecture?
- How are Site Data requirements derived from Node Inputs and Content-to-Composition mappings when the library Block has no Composition reference?
- What is the supported Classic execution strategy without unrestricted inclusion of arbitrary PHP?
- How are CSS/JS dependencies registered and delivered inside the iframe without leaking into WordPress Admin or neighboring Preview frames?
- Which content object/page is the source for a Block Preview, and how is that source selected deterministically without adding an editing workflow?
- What CSP and iframe sandbox policy is compatible with the supported Classic and Block cases?

These questions must be resolved by implementation evidence and tests. They must not be silently answered by inventing fallback content or by coupling Core to Lusoria.

## 8. Non-goals and constraints

- No Demo Data, DemoContentLoader or Demo Content Domain in Preview.
- No production content mutation.
- No dependency from Core or plugin to Lusoria, Temforge or Templix.
- No direct package-file access from the plugin.
- No unrestricted PHP execution from request-controlled paths.
- No Variant switching or Variant comparison feature.
- No reuse of build artifact output as if it were a live Preview response.

## 9. Verification status

This document was prepared from the current source on branch `architecture/theme-component-library`. It records source-level findings and a proposed design. No code, unit tests, WordPress integration tests or live Lusoria Preview were implemented or executed as part of this investigation.
