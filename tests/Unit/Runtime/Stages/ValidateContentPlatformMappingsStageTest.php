<?php
declare(strict_types=1);
namespace Tests\Unit\Runtime\Stages;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Application\Application;
use Rombt\ThemeCore\Application\ApplicationContext;
use Rombt\ThemeCore\Application\Contracts\ApplicationContextKeys;
use Rombt\ThemeCore\Artifacts\ArtifactCollection;
use Rombt\ThemeCore\Composition\Contracts\CompositionRuntimeInterface;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageId;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection;
use Rombt\ThemeCore\ContentData\ThemeIR\ContentPlatformMappingsThemeConcept;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticCollector;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticReportBuilder;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticsService;
use Rombt\ThemeCore\Platform\WordPress\WordPressPlatformProvider;
use Rombt\ThemeCore\Runtime\Context\ExecutionContext;
use Rombt\ThemeCore\Runtime\Session\BuildResources;
use Rombt\ThemeCore\Runtime\Session\BuildSession;
use Rombt\ThemeCore\Runtime\Session\SessionKeys;
use Rombt\ThemeCore\Runtime\Stages\ValidateContentPlatformMappingsStage;
use Rombt\ThemeCore\ThemeComponents\ComponentId;
use Rombt\ThemeCore\ThemeComponents\ThemeComponent;
use Rombt\ThemeCore\ThemeComponents\ThemeComponentCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionType;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionsComponent;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DiscoveredPackage;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\PackageId;
use Rombt\ThemeCore\ThemeConfiguration\ThemeConfigurationPackage;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PlatformExtensions\PlatformExtensionsConfiguration;
final class ValidateContentPlatformMappingsStageTest extends TestCase
{
    private function app(): Application
    {
        $app=new Application();
        $app->setContext(new ApplicationContext([ApplicationContextKeys::DIAGNOSTICS=>new DiagnosticsService(new DiagnosticCollector(),new DiagnosticReportBuilder())]));
        return $app;
    }
    private function session(bool $assigned=true, bool $customTemplate=true): BuildSession
    {
        $themeDomains=[];
        if($assigned)$themeDomains[]=new ConfigurationDomain(new DomainId('page-composition-assignments'),new PageCompositionAssignmentsConfiguration(['content_package'=>'content','assignments'=>['home'=>['composition'=>'landing']]]));
        $theme=new ThemeConfigurationPackage(new DiscoveredPackage(new PackageId('theme'),[],'/theme'),new DomainCollection($themeDomains));
        $session=new BuildSession('session',$theme,new BuildResources(),new ArtifactCollection());
        $model=new ContentModelConfiguration(['page'=>[
            'fields'=>['title'=>['type'=>'string','required'=>true],'content'=>['type'=>'formatted_content','required'=>false]],
            'relationships'=>['parent'=>['source_type'=>'page','target_type'=>'page','cardinality'=>'many-to-one','required'=>false]],
        ]]);
        $ext=new PlatformExtensionsConfiguration(['wordpress'=>[
            'content_types'=>['page'=>['native_type'=>'page']],
            'fields'=>['page'=>['title'=>['native_name'=>'post_title'],'content'=>['native_name'=>'post_content']]],
            'relationships'=>['page.parent'=>['native_relation'=>'hierarchical']],
        ]]);
        $session->setResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE,new ContentConfigurationPackage(new ContentPackageId('content'),'/content',[],new DomainCollection([
            new ConfigurationDomain(new DomainId('content-model'),$model),new ConfigurationDomain(new DomainId('platform-extensions'),$ext),
        ]),new ContentObjectCollection([new ContentObject('home','page',['title'=>'Home'],[])])));
        $composition = $customTemplate
            ? new Composition('landing', new CompositionType('template'), null, null, 'Landing', 'page-templates/landing.php')
            : new Composition('landing', new CompositionType('template'), null, null);
        $session->setResource(SessionKeys::THEME_COMPONENTS,new ThemeComponentCollection([new ThemeComponent(new ComponentId('compositions'),new CompositionsComponent(new CompositionCollection([$composition])))]));
        return $session;
    }
    private function context(BuildSession $session): ExecutionContext
    {
        return new ExecutionContext($session,$this->createStub(CompositionRuntimeInterface::class));
    }
    public function testSkipsWithoutAssignments(): void
    {
        $session=$this->session(false); $session->setResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE,null);
        $result=(new ValidateContentPlatformMappingsStage(new WordPressPlatformProvider()))->execute($this->context($session),new Application());
        self::assertTrue($result->isSuccess());
        self::assertNull($session->getResource(SessionKeys::CONTENT_PLATFORM_MAPPINGS_THEME_CONCEPT));
    }
    public function testStoresObjectToTemplateMapping(): void
    {
        $session=$this->session();
        $result=(new ValidateContentPlatformMappingsStage(new WordPressPlatformProvider()))->execute($this->context($session),$this->app());
        self::assertTrue($result->isSuccess(),$result->getError()?->getMessage()??'Stage failed');
        $concept=$session->getResource(SessionKeys::CONTENT_PLATFORM_MAPPINGS_THEME_CONCEPT);
        self::assertInstanceOf(ContentPlatformMappingsThemeConcept::class,$concept);
        self::assertSame(['home'=>'page-templates/landing.php'],$concept->templateIdentifiers());
    }
    public function testStoresStandardPageTemplateMappingWhenNoCustomTemplateIsDeclared(): void
    {
        $session = $this->session(true, false);
        $result = (new ValidateContentPlatformMappingsStage(new WordPressPlatformProvider()))
            ->execute($this->context($session), $this->app());

        self::assertTrue($result->isSuccess(), $result->getError()?->getMessage() ?? 'Stage failed');
        $concept = $session->getResource(SessionKeys::CONTENT_PLATFORM_MAPPINGS_THEME_CONCEPT);

        self::assertInstanceOf(ContentPlatformMappingsThemeConcept::class, $concept);
        self::assertSame(['home' => 'page.php'], $concept->templateIdentifiers());
    }

    public function testFailsWithoutPlatformExtensions(): void
    {
        $session=$this->session(); $package=$session->getResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE);
        $model=$package->domains()->get(new DomainId('content-model'));
        $session->setResource(SessionKeys::CONTENT_CONFIGURATION_PACKAGE,new ContentConfigurationPackage(new ContentPackageId('content'),'/content',[],new DomainCollection([$model]),$package->contentObjects()));
        $result=(new ValidateContentPlatformMappingsStage(new WordPressPlatformProvider()))->execute($this->context($session),$this->app());
        self::assertFalse($result->isSuccess());
        self::assertStringContainsString('platform-extensions',$result->getError()?->getMessage()??'');
    }
}
