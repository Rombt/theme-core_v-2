# Development Content Synchronization Contract

**Status:** Page/Media declaration export, Templix orchestration and the WordPress adapter are implemented. Page ownership/template writes and Media metadata/replacement rollback are implemented with integration coverage; the updated WordPress test suite and Lusoria acceptance remain to be confirmed. Multisite acceptance is outside the current Stage 9 scope.

## Source of truth

Theme Core v2 configuration packages are the sole source of truth for all content managed by Development Content Synchronization. WordPress is the target runtime and storage platform, not an independent authoring source for managed objects.

Consequences:

- Every synchronization reconciles managed WordPress objects to the current declaration.
- Manual edits to managed pages or media are overwritten by the next successful synchronization.
- Managed objects removed from the current declaration are deleted.
- WordPress objects not registered as managed by the matching project and site are never updated or deleted.
- No conflict-resolution mode exists for managed objects. The declaration always wins.

## Responsibility boundaries

- Theme Core v2 prepares and validates a versioned declaration from the current Content and Provisioning package state, including relevant Theme Configuration mappings.
- Templix detects relevant package/resource changes, starts the build, and orchestrates synchronization only after a successful build.
- The WordPress-side plugin uses native WordPress APIs and owns CMS mutations.
- The Compiler Pipeline does not call WordPress and performs no CMS mutations.
- OCDI remains the initial demo import mechanism. Ordinary development synchronization does not invoke OCDI.

## Transport

The selected transport is the WordPress REST API:

`POST /wp-json/templix-sync/v1/synchronize`

Authentication is delegated to WordPress REST authentication. For local development, use a dedicated WordPress user with an Application Password. The REST `permission_callback` requires an authenticated user and checks the `manage_options` capability in the requested target site's context before the synchronization callback validates or processes the declaration. Unauthenticated requests receive HTTP 401; authenticated users without the capability receive HTTP 403. The check is capability-based, not role-name-based: any role explicitly granted `manage_options` is eligible. No CMS mutations occur for denied requests.



## Authorization

- Authentication is required before the synchronization callback is invoked.
- The route permission callback checks `manage_options` in the requested site's context before declaration validation and before any CMS operation.
- The required capability is independent of a WordPress role name. Administrators normally have it; another role may be granted it explicitly.
- Unauthenticated requests are rejected with HTTP 401. Authenticated users without the capability are rejected with HTTP 403.
- Authorization failures must not create, update, replace or delete Pages or Attachments.
- The permission integration tests create managed Pages with an explicit `post_name` matching their stable test identity. This keeps the fixture deterministic and ensures assertions about unchanged slugs test authorization behavior rather than WordPress slug generation.

## Declaration v2

The JSON envelope contains:

- `format_version`: integer `2`;
- `project_id`: stable project identity;
- `blog_id`: target site ID (positive integer);
- `pages`: complete list of pages managed by this project;
- `media`: complete list of media attachments managed by this project.

Page fields: `id`, `title`, `content`, `slug`, `status`, optional `parent` stable page identity and required nullable `template`. `template` must always be present: a relative custom Page Template file path assigns the template; explicit `null` means no custom template and clears any previously assigned `_wp_page_template`. Omitting `template` is invalid. The exporter emits `null` when no explicit Page Template mapping exists. Page statuses now use the built-in WordPress identifiers directly: `publish`, `future`, `draft`, `pending` and `private`. Theme Core validates these values, Templix validates the same allowlist, and the WordPress adapter writes the value unchanged to `post_status`; no status mapping is performed. Legacy abstract values (`published`, `unpublished`) are rejected. Internal WordPress statuses (`trash`, `auto-draft`, `inherit`) and custom post statuses are not accepted. The declaration does not include a scheduled publication date, so `future` is not sufficient by itself to configure a complete scheduled publication.

Media fields: `id`, `file_name`, `mime_type`, `content_base64`, optional `title`, `alt`, `caption`, `description`.

Media references in page content use `{{media:STABLE_MEDIA_ID}}`. The adapter resolves them to the current attachment URL before saving page content. An unresolved reference is a synchronization failure; it is not silently removed.

Stable IDs are scoped by `project_id` and `blog_id`. Native WordPress IDs are platform mappings stored in WordPress metadata; they are not universal Content Object IDs.

The `pages` and `media` arrays are authoritative complete desired-state lists, not incremental patches. An empty list means that the project currently declares no managed objects of that type.

## Reconciliation semantics

For each declaration, the adapter:

1. Creates missing managed media and pages.
2. Updates existing managed objects to match the declaration, including parent hierarchy and page template. Parent relationships are resolved after all desired pages are upserted; template metadata is applied after parent assignments. Explicit `template: null` deletes `_wp_page_template`.
3. Skips unchanged objects.
4. After all desired media/page upserts and parent assignments succeed, permanently deletes stale managed pages and media absent from the declaration.
5. Leaves all objects without matching project ownership metadata untouched.

Deletion is deliberately deferred until desired-state upserts succeed. If an upsert or parent assignment fails, stale-object deletion is skipped for that request. If deletion itself partially fails, the operation report records the failures; resubmitting the same declaration safely retries reconciliation.

The adapter does not use manual-change hashes to protect local edits. Hashes may be retained for detecting unchanged state and avoiding unnecessary writes, but they never override the declaration. Ownership metadata and Page Template assignments are verified after writes; a failed verification is an operation failure and blocks stale deletion.

## Partial failure and idempotency

The endpoint returns an operation-level report. Successful earlier operations are not rolled back if a later operation fails. A repeated declaration is safe: stable identity lookup reuses existing managed objects, unchanged content is skipped, and incomplete operations can be retried.

A newly inserted Page is not considered successful until both project and stable-identity ownership metadata have been persisted and read back. If ownership persistence fails, the adapter attempts to remove the incomplete Page; cleanup failure is reported explicitly. Parent assignments, Page Template writes and the Page state hash are read back and verified. Any failure is reported and prevents stale-object deletion.

For existing Media, both file replacement and metadata-only updates are recoverable operations. The adapter snapshots the previous file reference, MIME type, attachment metadata, descriptive fields, alt text and managed metadata. On failure it restores the snapshot and verifies the restored state. A rollback that cannot be verified is reported as such; it is never reported as a successful restoration.

Stale Page and Attachment deletion is also retryable. A failed delete is included in the operation report, the request returns HTTP 207, and a subsequent identical declaration retries the remaining stale object without recreating successfully synchronized objects.

The response distinguishes complete, partial and failed outcomes. Templix must treat HTTP 207 and other partial/failed synchronization outcomes as workflow failures and must not report a successful browser reload as if synchronization succeeded.

## Page hierarchy and Page Templates

Page `parent` values are stable Provisioning Page IDs, never native WordPress IDs. The adapter resolves all declared pages first, then applies parent assignments using resolved native IDs. This supports multi-level hierarchies and parent changes on subsequent synchronizations. An omitted `parent` means a top-level page and is reconciled to `post_parent = 0`.

The `template` field is required and nullable in Declaration v2. A non-null value is the explicit theme-relative Page Template file path; `null` clears the custom template assignment. A missing field is a contract validation error, not an alias for `null`. The exporter emits the field for every page.

The current `TemplatesConfiguration` models template-to-composition relationships; the explicit `page_template.file` value is supplied by the Composition configuration. `DevelopmentSyncDeclarationProvider` validates each non-null file against the generated theme directory, not the Theme Configuration Package source directory. The generated directory is resolved using the same `paths.output` + `<package-id>-<architecture>` convention as `WriteThemeArtifactsStage`. This matters because `page_template.file` is a destination path for a generated WordPress theme artifact; it is not an expected source file under `resources/`. The path must be relative, use forward slashes, contain no empty, `.` or `..` segments, and have a `.php` extension. The target must exist as a regular file inside the generated theme directory. Absolute paths, backslash separators, directory targets, missing files and symbolic links in any path segment are rejected. A null template mapping remains valid and skips filesystem validation.

## Multisite

The request includes `blog_id`. The adapter validates the site, switches into its context, checks capabilities there, performs lookups and mutations in that context, and restores the original site in a `finally` block. Identity and ownership queries are site-local.

## Project configuration

Project-specific values belong in Lusoria's `package.php` under `development_sync`: enabled flag, project ID, endpoint, local credentials, blog ID, timeout and declaration path. Do not duplicate project settings in Templix or Theme Core configuration. Do not commit populated credentials.

## Theme Core v2 exporter status

The `DevelopmentSyncDeclarationExporter` exports Provisioning Pages and all
Content Objects whose Content Type is `media` from a loaded Content
Configuration Package:

- reads the page title and `formatted_content` resource;
- resolves parent relationships to Provisioning Page IDs;
- uses Provisioning Page IDs as stable declaration identities;
- validates the final payload through `DevelopmentSyncDeclaration`;
- performs no CMS operations and is not part of the Compiler Pipeline.

The exporter now includes all Content Objects whose Content Type is
`media`. Media Objects use the universal Content Object model: required
`file` and `mime_type` fields describe a package-relative source file;
optional `file_name`, `title`, `alt`, `caption` and `description` fields
provide the exported file name and attachment metadata. The exporter rejects
path traversal and symbolic links, verifies the actual MIME type, reads the
file bytes and serializes them as Base64. Media objects are exported in stable
ID order. Pages may reference declared Media Objects through
`{{media:STABLE_MEDIA_ID}}`; undeclared references fail export. Theme Assets
are never implicitly treated as managed WordPress Media Attachments.

This Media Content Object model feeds Development Content Sync. The initial OCDI import also resolves explicit `{{media:ID}}` references in
image `src` attributes. It packages the referenced Media files as theme
artifacts under `ocdi/media/` and writes those theme-local URLs into WXR.
Theme Assets remain a separate resource category and are never implicitly
converted into Content Media Objects.

Page-to-Composition Assignment is not implicitly mapped to a WordPress
Page Template. An explicit platform mapping is required before exporting
the optional `template` field.

## Application-level declaration provider

`DevelopmentSyncDeclarationProvider` is a separate application service,
outside the Compiler Pipeline. Given the currently selected
`ThemeConfigurationPackage`, it:

- reads the Content Package ID from the Page Composition Assignments domain;
- reads the Provisioning Package ID from
  `demo_import.provisioning_package`;
- loads both packages using the existing discovery, validation and loader
  mechanisms and the configured `content.packages_path` and
  `provisioning.packages_path`;
- invokes `DevelopmentSyncDeclarationExporter` and returns the validated
  declaration DTO.

The current CLI entry point is:

```powershell
php bin/export-development-sync.php --project-id=lusoria --blog-id=1
```

It writes exactly one JSON declaration to STDOUT. Errors are written to
STDERR and produce a non-zero exit code. Templix invokes this command after
a successful build, validates the declaration envelope, persists it to the
configured project-relative declaration path, and then submits it through the
WordPress REST API. The CLI remains outside the Compiler Pipeline.

The CLI uses the normal Theme Core application bootstrap to load the selected
Theme Package, but exits before Compiler Pipeline execution. The provider
does not perform CMS operations.

## Implementation boundary

The declaration DTO, Page/Media exporter, application provider, CLI entry point, WordPress-side adapter and Templix build → export → sync → reload workflow are implemented. The WordPress adapter returns before metadata writes when a Media Object is unchanged. Relevant-file watcher coverage is provided by Temforge integration-only watch groups configured by the project; debounce/coalescing verification, WordPress integration tests and real WordPress/Multisite acceptance remain open. Stage 9 must remain open until those items are complete and tested.


## Media payload limits and validation

Declaration v2 supports JPEG, PNG, GIF and WebP Media. Each file is limited to 5 MiB and the aggregate decoded Media payload is limited to 10 MiB. The exporter rejects empty or oversized files, verifies the detected MIME type, and confirms that the byte count remains stable while reading. The declaration DTO requires canonical non-empty Base64, safe file names and an extension that matches the declared MIME type. The WordPress adapter independently repeats these checks at the REST boundary and verifies the MIME type from the decoded bytes rather than trusting the client declaration.

MediaResourceResolver resolves every path segment and rejects symbolic links and paths outside the package root. Unit tests cover traversal and symbolic link escape attempts (the latter is skipped only on platforms that cannot create symbolic links).

## WordPress Attachment replacement

A replacement file is staged in the uploads directory and validated before mutating an existing Attachment. The adapter updates the attached file and post_mime_type, generates and verifies attachment metadata, and verifies the declared title, caption, description and alt text. Only after those operations succeed are the previous original and generated image sizes deleted. On failure, the previous file path, MIME type, image metadata, descriptive metadata, alt text and managed metadata are restored and read back for verification; the staged file and generated sizes are removed. Rollback verification also checks that the original file still exists and retains its pre-operation SHA-256 hash. Failed new Attachment creation removes the incomplete Attachment and all staged originals/derivatives, including when ownership metadata persistence fails. Cleanup is scoped to the staged basename and metadata-declared files, verifies physical deletion, and reports any remaining paths instead of claiming success. Metadata-only updates use the same restore-and-verify principle. The declared source filename is stored in project-owned metadata so filename-only changes are reconciled even when file bytes remain identical.

The receiving WordPress installation must allow request bodies large enough for the 10 MiB decoded aggregate payload plus Base64 and JSON overhead. Set PHP/WordPress request limits accordingly (at least 16 MiB is recommended).

## Acceptance coverage still required

The plugin must be exercised against a real WordPress Single Site test installation for create, repeat/skip, file replacement, MIME-type replacement, metadata-only updates, stale deletion, failed-create cleanup, failed replacement recovery, retry after stale deletion failure and unmanaged-object protection. These tests cannot be substituted by the Theme Core unit tests because the plugin depends on native WordPress APIs. Multisite site-isolation acceptance is explicitly outside the current Stage 9 scope.


## Running WordPress adapter integration tests

The adapter suite uses the official WordPress core PHPUnit test bootstrap. Set WP_TESTS_DIR to the WordPress core test suite directory (the directory containing includes/bootstrap.php), then run from the Theme Core v2 repository root:

```powershell
$env:WP_TESTS_DIR = 'PATH/TO/wordpress-develop/tests/phpunit'
vendor/bin/phpunit -c integrations/wordpress-adapter/phpunit.xml.dist
```

The image replacement fixtures require the PHP GD extension. The suite covers managed Media creation, failed-create staged-file cleanup and retry, unchanged repeat/skip, PNG-to-JPEG replacement, metadata-only updates, stale deletion, rollback after metadata-generation and metadata-write failures, retry after failed stale deletion, and preservation of unmanaged attachments. Page tests cover ownership metadata write failure, Page Template write failure, retry after failed stale deletion, and retry after a missing parent. Page tests also cover three-level hierarchy, parent changes on repeat synchronization, template assignment/change/reset, and rejection of a missing `template` field. The suite also contains a Multisite site-isolation test, but Multisite is not a completion requirement for the current Stage 9 scope.


## Status contract migration

Declaration format version 2 is intentionally incompatible with version 1 because Page status semantics changed. Theme Core v2, Templix and the WordPress adapter must be upgraded together. Existing Provisioning definitions using `published` or `unpublished` must be changed to native WordPress values (`publish` or an appropriate supported status). Version 1 declarations are rejected rather than silently translated. This makes the WordPress dependency explicit: Provisioning Page statuses are platform-specific, not CMS-neutral.
