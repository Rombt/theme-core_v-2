<?php
declare(strict_types=1);
namespace Tests\Unit\ContentData\Mapping;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ContentData\Configuration\ContentConfigurationPackage;
use Rombt\ThemeCore\ContentData\Configuration\ContentPackageId;
use Rombt\ThemeCore\ContentData\Mapping\ContentCompositionMappingResolver;
use Rombt\ThemeCore\ContentData\Objects\ContentObject;
use Rombt\ThemeCore\ContentData\Objects\ContentObjectCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\Composition;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNode;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionNodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Compositions\CompositionType;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\Node;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeCollection;
use Rombt\ThemeCore\ThemeComponents\Domains\Nodes\NodeType;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainCollection;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionMappingsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentModel\ContentModelConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodeInputCollection;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodeInputDefinition;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\NodeFunctionDefinitionCollection;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateTreeBuilder;
final class ContentCompositionMappingResolverTest extends TestCase
{
    public function testResolvesContentFieldIntoAssignedCompositionNodeInput(): void
    {
        $node = new Node(
            id:'hero', type:new NodeType('template'), resource:null, name:'Hero',
            rendering:Rendering::Inline,
            inputs:new NodeInputCollection([new NodeInputDefinition('title','string',true)]),
        );
        $root = new Composition('homepage',new CompositionType('template'),null,Rendering::Template);
        $root->setDefaultChildren(new CompositionNodeCollection([
            new CompositionNode('hero', 'hero', null, null, new CompositionNodeCollection()),
        ]));
        $contentModel = new ContentModelConfiguration(['page'=>[
            'fields'=>['title'=>['type'=>'string','required'=>true]],
        ]]);
        $package = new ContentConfigurationPackage(
            new ContentPackageId('site-content'),'/content',[],
            new DomainCollection([new ConfigurationDomain(new DomainId('content-model'),$contentModel)]),
            new ContentObjectCollection([new ContentObject('home','page',['title'=>'Home'],[])]),
        );
        $assignments = new PageCompositionAssignmentsConfiguration([
            'content_package'=>'site-content','assignments'=>['home'=>['composition'=>'homepage']],
        ]);
        $mappings = new ContentCompositionMappingsConfiguration(['mappings'=>[
            'site-content'=>['page'=>['homepage'=>[
                ['source'=>'title','target'=>['path'=>['hero'],'input'=>'title']],
            ]]],
        ]]);
        $resolver = new ContentCompositionMappingResolver(
            new TemplateTreeBuilder(new NodeCollection([$node]),new CompositionCollection([$root]),new NodeFunctionDefinitionCollection()),
            new NodeCollection([$node]),
            new CompositionCollection([$root]),
        );
        $result = $resolver->resolve('home',$package,$assignments,$mappings);
        self::assertTrue($result->isValid());
        self::assertCount(1,$result->inputs());
        self::assertSame('Home',$result->inputs()[0]->value());
        self::assertSame('hero/title',$result->inputs()[0]->path().'/'.$result->inputs()[0]->inputId());
    }
}