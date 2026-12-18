<?php
declare(strict_types=1);
namespace Tests\Unit\ThemeConfiguration\Domains\ContentCompositionMappings;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionMappingsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\ContentCompositionMappings\ContentCompositionMappingsValidator;
final class ContentCompositionMappingsTest extends TestCase
{
    public function testLoadsMappingScopedByPackageTypeAndComposition(): void
    {
        $configuration=new ContentCompositionMappingsConfiguration(['mappings'=>[
            'site-content'=>['page'=>['homepage'=>[[
                'source'=>'title','target'=>['path'=>['hero'],'input'=>'title'],
            ]]]],
        ]]);
        (new ContentCompositionMappingsValidator())->validate(new ConfigurationDomain(new DomainId('content-composition-mappings'),$configuration));
        self::assertSame('title',$configuration->find('site-content','page','homepage')[0]['source']);
        self::assertNull($configuration->find('other-content','page','homepage'));
    }
    public function testRejectsAmbiguousTargets(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $rules=[
            ['source'=>'title','target'=>['path'=>['hero'],'input'=>'title']],
            ['source'=>'content','target'=>['path'=>['hero'],'input'=>'title']],
        ];
        $configuration=new ContentCompositionMappingsConfiguration(['mappings'=>['site-content'=>['page'=>['homepage'=>$rules]]]]);
        (new ContentCompositionMappingsValidator())->validate(new ConfigurationDomain(new DomainId('content-composition-mappings'),$configuration));
    }
}