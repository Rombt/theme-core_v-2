<?php
declare(strict_types=1);
namespace Tests\Unit\Platform;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Platform\Contracts\ContentDataPlatformProviderInterface;
use Rombt\ThemeCore\Platform\WordPress\WordPressPlatformProvider;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionType;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsConfiguration;
final class WordPressPlatformProviderTest extends TestCase
{
    private function model(): ContentModelConfiguration
    {
        return new ContentModelConfiguration(['page'=>[
            'fields'=>['title'=>['type'=>'string','required'=>true],'content'=>['type'=>'formatted_content','required'=>false]],
            'relationships'=>['parent'=>['source_type'=>'page','target_type'=>'page','cardinality'=>'many-to-one','required'=>false]],
        ]]);
    }
    private function extensions(): PlatformExtensionsConfiguration
    {
        return new PlatformExtensionsConfiguration(['wordpress'=>[
            'content_types'=>['page'=>['native_type'=>'page']],
            'fields'=>['page'=>['title'=>['native_name'=>'post_title'],'content'=>['native_name'=>'post_content']]],
            'relationships'=>['page.parent'=>['native_relation'=>'hierarchical']],
        ]]);
    }
    public function testValidatesMappings(): void
    {
        $provider=new WordPressPlatformProvider();
        self::assertInstanceOf(ContentDataPlatformProviderInterface::class,$provider);
        $result=$provider->validateMappings($this->model(),$this->extensions());
        self::assertTrue($result->isValid());
        self::assertSame([],$result->errors());
    }
    public function testRejectsMissingOrUnsupportedMappings(): void
    {
        $ext=new PlatformExtensionsConfiguration(['wordpress'=>[
            'content_types'=>['page'=>['native_type'=>'post']],
            'fields'=>['page'=>['title'=>['native_name'=>'post_title']]],
            'relationships'=>['page.parent'=>['native_relation'=>'unsupported']],
        ]]);
        $result=(new WordPressPlatformProvider())->validateMappings($this->model(),$ext);
        self::assertFalse($result->isValid());
        self::assertCount(3,$result->errors());
    }
    public function testResolvesClassicPageTemplate(): void
    {
        $composition=new Composition('landing',new CompositionType('template'),null,null,'Landing','page-templates/landing.php');
        self::assertSame('page-templates/landing.php',(new WordPressPlatformProvider())->resolveCompositionTemplate($composition));
    }
    public function testResolvesStandardWordPressPageTemplateWhenNoCustomTemplateIsDeclared(): void
    {
        $provider = new WordPressPlatformProvider();

        $standardPage = new Composition('page', new CompositionType('template'), null, null);
        $anotherStandardPage = new Composition('article-page', new CompositionType('template'), null, null);

        self::assertSame('page.php', $provider->resolveCompositionTemplate($standardPage));
        self::assertSame('page.php', $provider->resolveCompositionTemplate($anotherStandardPage));
    }
    public function testRejectsInvalidTemplatePath(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new WordPressPlatformProvider())->resolveCompositionTemplate(new Composition('landing',new CompositionType('template'),null,null,'Landing','../landing.php'));
    }
}
