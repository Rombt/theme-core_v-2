# tc2 Initial Site Provisioning Package

This example declares the initial target state for pages supplied by
the `tc2-demo-content` Content Configuration Package.

- `package.php` identifies this Provisioning Package and its source
  Content Configuration Package.
- `domains/provisioning-definitions.php` declares target page slugs
  and statuses by referencing existing Content Objects.
- Page titles and content remain in the Content Configuration Package.
- Composition assignments remain in the Theme Configuration Package's
  `page-composition-assignments` domain.
- This package is declarative only. It does not import content or
  perform CMS operations.
