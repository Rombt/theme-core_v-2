# Templix Development Content Sync — WordPress adapter

This directory contains the standalone WordPress plugin used by Templix Development Content Synchronization.

## Installation

1. Create `wp-content/plugins/templix-development-content-sync/`.
2. Copy `templix-development-content-sync.php` into that directory.
3. Activate **Templix Development Content Sync** in WordPress.
4. Create a dedicated local development user whose role has the `manage_options` capability on the target site (the role does not have to be named Administrator).
5. Generate an Application Password for that user.
6. Configure the endpoint and credentials in the local Lusoria `package.php`. Never commit populated credentials.

The REST endpoint is:

`POST /wp-json/templix-sync/v1/synchronize`

Use the full site URL plus that path in `development_sync.endpoint`.

The REST permission callback requires authentication and checks `manage_options` on the requested target site before declaration validation or synchronization. Requests without authentication receive HTTP 401; authenticated users without the capability receive HTTP 403. Denied requests do not mutate WordPress content.

## Integration tests

Run the adapter integration suite from the Theme Core v2 repository root after setting `WP_TESTS_DIR` to the WordPress core test suite directory:

```powershell
$env:WP_TESTS_DIR = 'PATH/TO/wordpress-develop/tests/phpunit'
vendor/bin/phpunit -c integrations/wordpress-adapter/phpunit.xml.dist --display-errors --display-warnings
```

The permissions tests use explicit stable slugs for managed Page fixtures so that slug-preservation assertions are independent of WordPress title-to-slug generation.

## Contract

The plugin accepts Development Sync declaration format version 1:

- `project_id` and positive `blog_id`;
- complete `pages` and `media` lists;
- stable object identities scoped to project and target blog.

It uses WordPress native APIs to create/update Pages and image Attachments, resolve `{{media:ID}}` references, restore page hierarchy and template metadata, and delete stale managed objects after all desired upserts succeed.

For Pages, the declaration is authoritative for all transported fields:

- required: `id`, `title`, `content`, `slug`, `status`;
- optional: `parent` (stable Provisioning Page ID) and `template` (WordPress page-template file; `null`/omitted clears the assigned template).

A subsequent synchronization overwrites manual WordPress edits to these managed fields. Parent references are resolved against Page IDs in the same complete declaration. The Theme Core v2 exporter derives the page identity, slug and status from Provisioning, title/content and parent relationship from Content Data, and template from Page-to-Composition Assignments and Composition metadata.

Ownership is recorded in private post metadata. Objects without matching project ownership metadata are never changed or deleted. Partial operations are reported and can be retried by submitting the same declaration. In Multisite, the plugin switches to the requested blog, checks capabilities there, and restores the original blog context.

## Development-only warning

The declaration is authoritative. Manual changes to managed objects are overwritten; managed objects removed from the declaration are permanently deleted after successful upserts. Do not point this endpoint at production content.

The plugin supports Pages and image Attachments. Theme Core v2 exports Pages and declared Media Content Objects; Media files are transferred in the declaration and resolved in managed Page content through `{{media:ID}}` references.
