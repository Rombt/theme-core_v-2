# Templix WordPress Adapter

This directory contains the WordPress-side REST adapter plugin for Development Content Synchronization.

## Install

Copy this directory into `wp-content/plugins/templix-development-content-sync` and activate it. The endpoint is:

`POST /wp-json/templix-sync/v1/synchronize`

Authenticate using WordPress REST API Application Passwords. The authenticated account must have `manage_options` on the requested site. Do not expose the endpoint to anonymous requests.

## Request

The request body is the version 1 declaration described in `_info/CONTENT DATA/DEVELOPMENT CONTENT SYNCHRONIZATION CONTRACT.md`. Media files are sent as base64-encoded bytes; page content can refer to them with `{{media:stable-media-id}}`.

## Policies

The default conflict behavior is report-and-preserve. For local development only, a caller may set the request's optional `conflict_policy` to `overwrite`; any other value falls back to `report`. Objects absent from a declaration are not deleted. The response reports each operation and may return HTTP 207 for partial failures.

The plugin scopes stable identity metadata to project and current blog. It uses WordPress APIs for posts, attachments and uploads. It does not call OCDI and does not run inside the Theme Core compiler.
