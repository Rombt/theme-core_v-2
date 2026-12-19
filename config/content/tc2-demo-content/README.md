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
<img src="resources/images/about-illustration.svg"
     alt="Abstract landscape illustration">
```

The image is deliberately part of the single `formatted_content` value.
There is no separate image field in the Page Content Type.

The image path identifies a source resource inside this package. It is
not a public URL for a live WordPress site. The Compiler Pipeline does
not upload the image to WordPress or rewrite the HTML `src` attribute.
A future external Demo Content Import / Provisioning implementation
must transfer the image to the platform's media storage and update the
HTML reference as required.

## Theme mapping

The `tc2-test` Theme Configuration Package assigns `about` to its
dedicated `page-about` Composition and maps:

- `page.title` to `page-content.title`;
- `page.content` to `page-content.content`.

The Content Configuration Package provides source content. It does not
create pages or media in a running CMS.
