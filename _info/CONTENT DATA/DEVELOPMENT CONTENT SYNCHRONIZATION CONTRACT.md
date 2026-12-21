# Development Content Synchronization Contract

**Status:** contract v1 foundation; pipeline export and workflow integration remain in progress.

## Responsibility boundaries

- Theme Core v2 prepares and validates a versioned declaration. The Compiler Pipeline does not call WordPress and performs no CMS mutations.
- Templix reads the project's development-sync configuration, orchestrates the successful-build → declaration → adapter request sequence, and reports the result.
- The WordPress-side adapter is a WordPress plugin. It uses native WordPress APIs and owns CMS mutations.
- OCDI remains the initial demo import mechanism. Ordinary development synchronization does not invoke OCDI.

## Transport decision

The selected transport is the WordPress REST API. The target site exposes:

`POST /wp-json/templix-sync/v1/synchronize`

Authentication is delegated to WordPress REST authentication. For local development, use a dedicated WordPress user with the Application Password mechanism and only the capabilities needed by the adapter. The endpoint additionally checks `manage_options` in the selected site context.

## Declaration v1

The JSON envelope contains:

- `format_version`: integer `1`;
- `project_id`: stable project identity;
- `blog_id`: target site ID (positive integer);
- `pages`: managed page declarations;
- `media`: managed local image declarations.

Page fields: `id`, `title`, `content`, `slug`, `status`, optional `parent` stable page identity and optional `template`. The CMS-neutral status values are `published`, `draft` and `unpublished`; the WordPress adapter maps `published` to `publish` and the two non-published states to `draft`.

Media fields: `id`, `file_name`, `mime_type`, `content_base64`, optional `title`, `alt`, `caption`, `description`.

Media references in page content use `{{media:STABLE_MEDIA_ID}}`. The adapter resolves them to the attachment URL before saving page content.

Stable IDs are scoped by `project_id` and `blog_id`. WordPress post/attachment IDs are stored as platform mappings in WordPress metadata; they are not universal Content Object IDs.

## Idempotency and conflict behavior

The adapter stores the last synchronized hash of managed fields. Before updating an existing object it compares the current WordPress state with that hash:

- `report`: report the conflict and leave the manually changed object untouched;
- `overwrite`: apply the declaration and refresh the stored hash.

New objects are created once and tagged with project and stable identity metadata. A repeated identical declaration updates neither content nor media unnecessarily.

Automatic deletion is deliberately unsupported in v1. Objects absent from a later declaration are retained. Media files are written through WordPress upload APIs and registered as Media Attachments.

## Partial failure

The endpoint returns an operation-level report. Successful earlier operations are not rolled back if a later operation fails. The same declaration can be submitted again: identity lookup makes completed operations safe to revisit. The response distinguishes complete, partial and failed outcomes.

## Multisite

The request includes `blog_id`. The adapter validates the site, switches into its context, checks capabilities there, performs all lookups and mutations in that context, and restores the original site in a `finally` block. Identity metadata and lookup are site-local.

## Project configuration

Project-specific values belong in the Lusoria package entry point (`package.php`) under `development_sync`. The adapter implementation and its defaults remain in the component. Secrets are currently permitted in the local project configuration by the agreed development-stage decision; do not commit populated credentials.

## Implementation boundary

This contract and the validated declaration DTO are the first implementation slice. The full Theme Core pipeline exporter, Templix configuration reader/client registration and Development Workflow sequencing, file-watch expansion, integration tests and real WordPress/Multisite acceptance still need implementation and verification. Stage 9 must remain open until those items are complete.
