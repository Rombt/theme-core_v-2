<?php
declare(strict_types=1);
namespace Rombt\ThemeCore\Platform\WordPress;
use Rombt\ThemeCore\Artifacts\Templates\ClassicTemplatePathResolver;
use Rombt\ThemeCore\ContentData\Platform\Contracts\ContentDataPlatformProviderInterface;
use Rombt\ThemeCore\ContentData\Platform\ContentPlatformMappingValidationResult;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticContext;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticEntry;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\Platform\Contracts\PlatformArtifactGeneratorFactoryInterface;
use Rombt\ThemeCore\Platform\Contracts\PlatformProviderInterface;
use Rombt\ThemeCore\Platform\PlatformCapability;
use Rombt\ThemeCore\Platform\PlatformDescriptor;
use Rombt\ThemeCore\Platform\PlatformId;
use Rombt\ThemeCore\Platform\TargetPlatform;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsConfiguration;
final class WordPressPlatformProvider implements PlatformProviderInterface, ContentDataPlatformProviderInterface
{
    private PlatformDescriptor $descriptor;
    public function __construct(string $version='6.x')
    {
        $this->descriptor=new PlatformDescriptor(new PlatformId('wordpress'),$version,[
            new PlatformCapability('rendering.classic'),new PlatformCapability('rendering.block'),
            new PlatformCapability('assets.registration'),new PlatformCapability('functions.php'),
        ]);
    }
    public function descriptor(): PlatformDescriptor { return $this->descriptor; }
    public function supports(TargetPlatform $target): bool
    {
        return $target->id()->value()==='wordpress' && in_array($target->versionConstraint(),['*','6.x','^6.0'],true);
    }
    public function artifactGeneratorFactory(): PlatformArtifactGeneratorFactoryInterface { return new WordPressArtifactGeneratorFactory(); }
    public function validateMappings(ContentModelConfiguration $model,PlatformExtensionsConfiguration $extensions): ContentPlatformMappingValidationResult
    {
        $errors=[]; $wp=$extensions->platforms()['wordpress']??[];
        $this->assertMapping($errors,$wp['content_types']['page']['native_type']??null,'page','native_type','page');
        $this->assertMapping($errors,$wp['fields']['page']['title']['native_name']??null,'page.title','native_name','post_title');
        $this->assertMapping($errors,$wp['fields']['page']['content']['native_name']??null,'page.content','native_name','post_content');
        $this->assertMapping($errors,$wp['relationships']['page.parent']['native_relation']??null,'page.parent','native_relation','hierarchical');
        $page=$model->contentTypes()['page']??null;
        if(!is_array($page))$errors[]=$this->error('Content Model must define Content Type "page".',['content_type'=>'page']);
        else {
            $fields=$page['fields']??[];
            if(($fields['title']['type']??null)!=='string')$errors[]=$this->error('Content Type "page" must define field "title" with type "string".',['content_type'=>'page','field'=>'title']);
            if(($fields['content']['type']??null)!=='formatted_content')$errors[]=$this->error('Content Type "page" must define field "content" with type "formatted_content".',['content_type'=>'page','field'=>'content']);
            $parent=$page['relationships']['parent']??null;
            if(!is_array($parent)||($parent['source_type']??null)!=='page'||($parent['target_type']??null)!=='page'||($parent['cardinality']??null)!=='many-to-one')$errors[]=$this->error('Content Type "page" must define the many-to-one self-relationship "parent".',['content_type'=>'page','relationship'=>'parent']);
        }
        return new ContentPlatformMappingValidationResult($errors);
    }
    public function resolveCompositionTemplate(Composition $composition): string
    {
        $file=$composition->pageTemplateFile();
        if($file===null)throw new \RuntimeException(sprintf('Composition "%s" must declare page_template.file for WordPress Classic Page mapping.',$composition->id()));
        return (new ClassicTemplatePathResolver())->pageTemplateDestination($file);
    }
    /** @param list<DiagnosticEntry> $errors */
    private function assertMapping(array &$errors,mixed $actual,string $subject,string $key,string $expected): void
    {
        if($actual!==$expected)$errors[]=$this->error(sprintf('WordPress Platform Extension mapping "%s.%s" must be "%s".',$subject,$key,$expected),['mapping'=>$subject,'expected'=>$expected,'actual'=>$actual]);
    }
    /** @param array<string,mixed> $metadata */
    private function error(string $message,array $metadata): DiagnosticEntry
    {
        return new DiagnosticEntry(DiagnosticLevel::ERROR,$message,new DiagnosticContext($metadata+['platform'=>'wordpress']),$metadata,new \DateTimeImmutable());
    }
}
