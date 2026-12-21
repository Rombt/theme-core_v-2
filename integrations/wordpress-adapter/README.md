# Templix WordPress Adapter

This directory contains the WordPress-side REST adapter plugin for Development Content Synchronization.

## Install

Copy this directory into `wp-content/plugins/templix-development-content-sync` and activate it. The endpoint is:

`POST /wp-json/templix-sync/v1/synchronize`

Authenticate using WordPress REST API Application Passwords. The authenticated account must have `manage_options` on the requested site. Do not expose the endpoint to anonymous requests.

## Request

The request body is the complete version 1 desired-state declaration described in `_info/CONTENT DATA/DEVELOPMENT CONTENT SYNCHRONIZATION CONTRACT.md`. The `pages` and `media` arrays are authoritative lists of all objects managed by the project and target site. Media files are base64 encoded; page content can refer to them with `{{media:stable-media-id}}`.

## Reconciliation policy

The configuration package is the only source of truth for managed objects:

- existing managed pages and media are overwritten to match the declaration, including manual changes;
- managed pages and attachments absent from the declaration are permanently deleted;
- deletion starts only after all desired media/page updates and page-parent assignments succeed;
- objects without matching project ownership metadata are never selected for update or deletion;
- repeating the same declaration is safe.

There is no conflict policy. The adapter reports every create, update, skip and delete operation. A partial failure can be retried by submitting the same declaration again.

The plugin scopes stable identity metadata by project and current blog. It uses native WordPress APIs for posts, attachments and uploads. It does not call OCDI and does not run inside the Theme Core compiler.
