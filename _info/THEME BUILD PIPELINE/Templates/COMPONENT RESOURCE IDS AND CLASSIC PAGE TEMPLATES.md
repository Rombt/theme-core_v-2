# Component Resource IDs and Classic WordPress Page Templates

## 1. Component Resource IDs

A component Resource ID is a logical, slash-separated relative identifier.
It is shared by Nodes and Compositions and maps directly to the directory
under `resources/components/`.

Examples:

- `header`
- `page/full-width`
- `page/with-sidebar`
- `navigation/primary`

The representation files are architecture-specific:

```text
resources/components/page/full-width/classic.php
resources/components/page/full-width/block.html
```

A one-segment ID remains supported, preserving existing packages.

Each segment must begin with an ASCII letter or digit and may contain
letters, digits, dots, underscores, and hyphens. Empty segments, dot
segments, absolute paths, backslashes, and traversal are invalid. Existing
symlinks may not redirect a component resource outside the configured
resource root.

A shared `ComponentResourcePathResolver` owns conversion of the logical ID
to a physical representation or Node function implementation path. The same
resolution contract is used by preparation, Classic/Block materializers,
and Classic/Block Functions renderers.

This convention applies only to component resources. Asset Resource paths
and standalone Functions resource paths retain their separate contracts.

## 2. Classic WordPress Page Templates

A Composition with no `page_template` metadata uses the standard
WordPress Page template, `page.php`. This is the default and is not an
error. Multiple Compositions may use this standard template because the
Content Platform Mapping stores the resolved identifier per Content Object;
it does not generate a separate template file for each mapping.
The `page.php` identifier represents the default template selection; it
must not be written as a custom `_wp_page_template` value. Provisioning
should leave that metadata unset for the default case.

A custom WordPress Page Template is declared only when both `type` and
`rendering` are `template`:

```php
return [
    'page-full-width' => [
        'type' => 'template',
        'rendering' => 'template',
        'resource' => 'page/full-width',
        'page_template' => [
            'name' => 'Full Width',
            'file' => 'page-templates/full-width.php',
        ],
    ],
    'page-with-sidebar' => [
        'type' => 'template',
        'rendering' => 'template',
        'resource' => 'page/with-sidebar',
        'page_template' => [
            'name' => 'With Sidebar',
            'file' => 'page-templates/with-sidebar.php',
        ],
    ],
];
```

The fields have distinct responsibilities:

- Composition ID identifies the declared Composition.
- `resource` identifies the source representation under `resources/components/`.
- `page_template.name` becomes the WordPress `Template Name` header.
- `page_template.file` is the explicit generated destination.

The destination must be a relative PHP path below `page-templates/`.
Duplicate destinations are rejected. The generated PHP file starts with
the WordPress Template Name header.

This metadata is passed from Composition through ThemeComponents into
ThemeIR. The Classic Artifact Generator uses the explicit destination and
header. Ordinary Templates retain their existing destination behavior.
Block Artifact Generation rejects this Classic-specific metadata.

A separate Page Templates Domain is not introduced: this capability is
expressed as metadata on an existing Template Composition.

## 3. Package Architecture Declaration

Every theme package must declare exactly one supported architecture in
`package.php`, either `classic` or `block`. The declaration may be placed
under `build.architectures`:

```php
return [
    'build' => [
        'architectures' => ['classic'],
    ],
    // domains ...
];
```

A missing declaration, an empty list, or multiple architectures is rejected
before configuration domains are loaded. An unknown value is reported as an
unsupported architecture.


## 4. Structural Template Roots

A Composition declared with `rendering => 'template'` defines a standalone
Template Artifact. Its `resource` field is optional:

- With `resource`, the Template uses the Resource-based strategy and inserts
  children through the Resource's `@slot_N` placeholders.
- Without `resource`, the Template is a structural root. Its direct children
  are materialized independently and concatenated in declaration order,
  separated by a blank line.
- A structural root with no children produces an empty Template Artifact.
- Direct children of a structural root must omit `slot`. A non-null slot is
  diagnosed as an error and that child is excluded; sibling children continue.

This Resource-less behavior is limited to root Template Compositions. It does
not make Resource optional for ordinary Resource-based Nodes or Compositions,
and it does not change slot handling inside Resource-based parents.
