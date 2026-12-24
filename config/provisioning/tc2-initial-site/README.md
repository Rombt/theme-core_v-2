# tc2 Initial Site Provisioning Package

This example declares the initial target state for pages supplied by
the `tc2-demo-content` Content Configuration Package.

- `package.php` identifies this Provisioning Package and its source
  Content Configuration Package.
- `domains/provisioning-definitions.php` declares target page slugs
  and statuses by referencing existing Content Objects.
  Page statuses use the supported native WordPress values: `publish`,
  `future`, `draft`, `pending` or `private`.
- Page titles and content remain in the Content Configuration Package.
- Composition assignments remain in the Theme Configuration Package's
  `page-composition-assignments` domain.
- This package is declarative only. It does not import content or
  perform CMS operations.


## WordPress demo import

This package is selected by the tc2-test Theme Configuration Package
through demo_import.provisioning_package.

The front_page declaration references the Provisioning Page ID home.
The generated OCDI after-import callback uses that declaration to
assign the imported Home page as the static front page.

The package remains declarative. It does not invoke WordPress APIs or
perform an import. OCDI performs the import after an administrator
starts it in the WordPress dashboard.
