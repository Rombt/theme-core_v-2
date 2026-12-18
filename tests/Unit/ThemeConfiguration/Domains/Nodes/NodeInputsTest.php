<?php
declare(strict_types=1);
namespace Tests\Unit\ThemeConfiguration\Domains\Nodes;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\Nodes\NodesValidator;
final class NodeInputsTest extends TestCase
{
    public function testBuildsAndValidatesNodeInputs(): void
    {
        $configuration = new NodesConfiguration(['hero'=>[
            'type'=>'template','name'=>'Hero',
            'inputs'=>[
                'title'=>['type'=>'string','required'=>true],
                'subtitle'=>['type'=>'string','required'=>false,'default'=>'Welcome'],
            ],
        ]]);
        (new NodesValidator())->validate(new ConfigurationDomain(new DomainId('nodes'), $configuration));
        $inputs = $configuration->nodes()->find('hero')->inputs();
        self::assertTrue($inputs->find('title')->required());
        self::assertSame('Welcome', $inputs->find('subtitle')->default());
        self::assertTrue($inputs->find('subtitle')->hasDefault());
    }
    public function testRejectsUnsupportedNodeInputType(): void
    {
        $this->expectException(\RuntimeException::class);
        $configuration = new NodesConfiguration(['hero'=>['type'=>'template','name'=>'Hero','inputs'=>['title'=>['type'=>'unknown']]]]);
        (new NodesValidator())->validate(new ConfigurationDomain(new DomainId('nodes'), $configuration));
    }
}