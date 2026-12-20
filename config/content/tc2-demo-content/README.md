# Content Configuration Package — tc2-demo-content

This package supplies the CMS-independent Page model and the sample
content objects used by the `tc2-test` Theme Configuration Package.

## Page model

The `page` Content Type declares:

- `title`: required `string`;
- `content`: optional `formatted_content`, represented by a relative
  POSIX path to an HTML resource;
- `parent`: optional many-to-one relationship to another Page.

## About page example

`demo-content/about.php` defines the `about` object:

- title: `About`;
- content resource: `resources/content/about.html`.

The HTML resource contains the page text and an embedded image:

```html
<img src="resources/assets/image/index/classic/test_1.jpg"
     alt="Demo image used for media import testing">
```

The image is deliberately part of the single `formatted_content` value.
There is no separate image field in the Page Content Type.

The image path identifies the existing JPEG source asset
`resources/assets/image/index/classic/test_1.jpg` in the associated
`tc2-test` Theme Configuration Package. It is a test fixture, not a
public URL for a live WordPress site and not a file copied into this
Content Configuration Package. The Compiler Pipeline does not upload the image to WordPress or
mutate the source HTML. During Stage 8 demo package generation, the
WordPress Platform Provider resolves this registered Theme Image Asset,
emits a WXR Media Attachment and rewrites only the generated WXR HTML
reference. The source Content Object and its formatted-content resource
remain unchanged and CMS-independent.

## Theme mapping

The `tc2-test` Theme Configuration Package assigns `about` to its
dedicated `page-about` Composition and maps:

- `page.title` to `page-content.title`;
- `page.content` to `page-content.content`.

The Content Configuration Package provides source content. It does not
create pages or media in a running CMS.


## WordPress Demo Content Import

The current WXR demo import supports WordPress Pages and local Theme
Image Assets referenced by img[src] in formatted content. The test
JPEG is imported as a WordPress Media Attachment through OCDI.
No SVG conversion or general-purpose media model is implemented.
