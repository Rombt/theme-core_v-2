<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Platform\WordPress\DemoImport;

use InvalidArgumentException;

final readonly class WordPressWxrGenerator
{
    private const string DATE = '2024-01-01 00:00:00';

    /**
     * @param list<array{
     *   id:int,
     *   object_id:string,
     *   slug:string,
     *   status:string,
     *   title:string,
     *   content:string,
     *   parent_id:int,
     *   template:?string
     * }> $pages
     * @param list<array{id:int,path:string,mime_type:string,title:string,alt?:string,caption?:string,description?:string}> $attachments
     */
    public function generate(string $packageId, string $siteName, array $pages, array $attachments): string
    {
        if ($packageId === '' || $siteName === '') {
            throw new InvalidArgumentException('WXR package ID and site name must not be empty.');
        }

        $items = [];
        foreach ($attachments as $attachment) {
            $items[] = $this->attachmentItem($packageId, $attachment);
        }
        foreach ($pages as $page) {
            $items[] = $this->pageItem($packageId, $page);
        }

        return '<?xml version="1.0" encoding="UTF-8" ?>' . "\n"
            . '<rss version="2.0"'
            . ' xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/"'
            . ' xmlns:content="http://purl.org/rss/1.0/modules/content/"'
            . ' xmlns:wfw="http://wellformedweb.org/CommentAPI/"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
            . ' xmlns:wp="http://wordpress.org/export/1.2/">' . "\n"
            . "<channel>\n"
            . '<title>' . $this->xmlText($siteName) . "</title>\n"
            . "<link>https://theme-core.invalid/</link>\n"
            . '<description>' . $this->xmlText('Theme Core demo content package') . "</description>\n"
            . "<pubDate>Mon, 01 Jan 2024 00:00:00 +0000</pubDate>\n"
            . "<language>en-US</language>\n"
            . "<wp:wxr_version>1.2</wp:wxr_version>\n"
            . "<wp:base_site_url>https://theme-core.invalid/</wp:base_site_url>\n"
            . "<wp:base_blog_url>https://theme-core.invalid/</wp:base_blog_url>\n"
            . implode("\n", $items)
            . "\n</channel>\n</rss>\n";
    }

    /**
     * @param array{id:int,path:string,mime_type:string,title:string,alt?:string,caption?:string,description?:string} $attachment
     */
    private function attachmentItem(string $packageId, array $attachment): string
    {
        $id = $attachment['id'];
        $path = $attachment['path'];
        $guid = 'https://theme-core.invalid/' . rawurlencode($packageId) . '/attachment/' . $this->urlPath($path);
        $url = '__THEME_CORE_THEME_ASSET_BASE_URL__/' . $this->urlPath($path);

        return "<item>\n"
            . '<title>' . $this->cdata($attachment['title']) . "</title>\n"
            . '<link>https://theme-core.invalid/?attachment_id=' . $id . "</link>\n"
            . '<pubDate>Mon, 01 Jan 2024 00:00:00 +0000</pubDate>' . "\n"
            . '<dc:creator>' . $this->cdata('theme-core-demo') . "</dc:creator>\n"
            . '<guid isPermaLink="false">' . $this->xmlText($guid) . "</guid>\n"
            . "<description></description>\n"
            . '<content:encoded>' . $this->cdata($attachment['description'] ?? '') . "</content:encoded>\n"
            . '<excerpt:encoded>' . $this->cdata($attachment['caption'] ?? '') . "</excerpt:encoded>\n"
            . "<wp:post_id>{$id}</wp:post_id>\n"
            . '<wp:post_date>' . self::DATE . "</wp:post_date>\n"
            . '<wp:post_date_gmt>' . self::DATE . "</wp:post_date_gmt>\n"
            . "<wp:comment_status>closed</wp:comment_status>\n"
            . "<wp:ping_status>closed</wp:ping_status>\n"
            . '<wp:post_name>' . $this->xmlText(pathinfo($path, PATHINFO_FILENAME)) . "</wp:post_name>\n"
            . "<wp:status>inherit</wp:status>\n"
            . "<wp:post_parent>0</wp:post_parent>\n"
            . "<wp:menu_order>0</wp:menu_order>\n"
            . "<wp:post_type>attachment</wp:post_type>\n"
            . '<wp:post_mime_type>' . $this->xmlText($attachment['mime_type']) . "</wp:post_mime_type>\n"
            . "<wp:post_password></wp:post_password>\n"
            . "<wp:is_sticky>0</wp:is_sticky>\n"
            . '<wp:attachment_url>' . $this->cdata($url) . "</wp:attachment_url>\n"
            . '<wp:postmeta><wp:meta_key>_wp_attachment_image_alt</wp:meta_key><wp:meta_value>'
            . $this->cdata($attachment['alt'] ?? $attachment['title'])
            . "</wp:meta_value></wp:postmeta>\n"
            . "</item>";
    }

    /**
     * @param array{
     *   id:int,
     *   object_id:string,
     *   slug:string,
     *   status:string,
     *   title:string,
     *   content:string,
     *   parent_id:int,
     *   template:?string
     * } $page
     */
    private function pageItem(string $packageId, array $page): string
    {
        $id = $page['id'];
        $guid = 'https://theme-core.invalid/' . rawurlencode($packageId) . '/page/' . rawurlencode($page['object_id']);
        $item = "<item>\n"
            . '<title>' . $this->cdata($page['title']) . "</title>\n"
            . '<link>https://theme-core.invalid/?page_id=' . $id . "</link>\n"
            . "<pubDate>Mon, 01 Jan 2024 00:00:00 +0000</pubDate>\n"
            . '<dc:creator>' . $this->cdata('theme-core-demo') . "</dc:creator>\n"
            . '<guid isPermaLink="false">' . $this->xmlText($guid) . "</guid>\n"
            . "<description></description>\n"
            . '<content:encoded>' . $this->cdata($page['content']) . "</content:encoded>\n"
            . "<excerpt:encoded><![CDATA[]]></excerpt:encoded>\n"
            . "<wp:post_id>{$id}</wp:post_id>\n"
            . '<wp:post_date>' . self::DATE . "</wp:post_date>\n"
            . '<wp:post_date_gmt>' . self::DATE . "</wp:post_date_gmt>\n"
            . "<wp:comment_status>closed</wp:comment_status>\n"
            . "<wp:ping_status>closed</wp:ping_status>\n"
            . '<wp:post_name>' . $this->xmlText($page['slug']) . "</wp:post_name>\n"
            . '<wp:status>' . $this->xmlText($page['status']) . "</wp:status>\n"
            . '<wp:post_parent>' . $page['parent_id'] . "</wp:post_parent>\n"
            . "<wp:menu_order>0</wp:menu_order>\n"
            . "<wp:post_type>page</wp:post_type>\n"
            . "<wp:post_password></wp:post_password>\n"
            . "<wp:is_sticky>0</wp:is_sticky>\n";

        if ($page['template'] !== null && $page['template'] !== '' && $page['template'] !== 'page.php') {
            $item .= '<wp:postmeta><wp:meta_key>_wp_page_template</wp:meta_key><wp:meta_value>'
                . $this->cdata($page['template'])
                . "</wp:meta_value></wp:postmeta>\n";
        }

        return $item . "</item>";
    }

    private function cdata(string $value): string
    {
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $value) . ']]>';
    }

    private function xmlText(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function urlPath(string $path): string
    {
        return str_replace('%2F', '/', rawurlencode(str_replace('\\', '/', $path)));
    }
}
