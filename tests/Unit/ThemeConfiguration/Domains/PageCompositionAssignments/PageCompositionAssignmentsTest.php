<?php
declare(strict_types=1);
namespace Tests\Unit\ThemeConfiguration\Domains\PageCompositionAssignments;
use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\ThemeConfiguration\ConfigurationDomain;
use Rombt\ThemeCore\ThemeConfiguration\DomainId;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsConfiguration;
use Rombt\ThemeCore\ThemeConfiguration\Domains\PageCompositionAssignments\PageCompositionAssignmentsValidator;
final class PageCompositionAssignmentsTest extends TestCase
{
    public function testLoadsPackageScopedAssignments(): void
    {
        $configuration = new PageCompositionAssignmentsConfiguration([
            'content_package'=>'site-content',
            'assignments'=>['home'=>['composition'=>'homepage']],
        ]);
        (new PageCompositionAssignmentsValidator())->validate(new ConfigurationDomain(new DomainId('page-composition-assignments'), $configuration));
        self::assertSame('site-content', $configuration->contentPackage());
        self::assertSame('homepage', $configuration->assignments()['home']);
    }
    public function testRejectsUnknownAssignmentKeys(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new PageCompositionAssignmentsConfiguration(['content_package'=>'site-content','assignments'=>['home'=>['composition'=>'homepage','layout'=>'x']]]);
    }
}