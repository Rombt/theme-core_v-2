<?php

declare(strict_types=1);

namespace Tests\Unit\Artifacts\Templates;

use PHPUnit\Framework\TestCase;
use Rombt\ThemeCore\Artifacts\Templates\TemplateMaterializationResult;
use Rombt\ThemeCore\Artifacts\Templates\TemplateSlotMaterializer;
use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\ThemeComponents\Domains\Rendering\Rendering;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateIdentity;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateNodeType;

final class TemplateSlotMaterializerTest extends TestCase
{
    public function testMaterializesAllChildrenAssignedToTheSameSlotInDeclarationOrder(): void
    {
        $children = [
            $this->child('column-a', 1),
            $this->child('column-b', 1),
            $this->child('column-c', 1),
        ];
        $materialized = [];
        $diagnostics = [];

        $result = TemplateSlotMaterializer::materialize(
            '<div>@slot_1</div>',
            $children,
            static function (TemplateNode $child) use (&$materialized): TemplateMaterializationResult {
                $materialized[] = $child->id();

                return new TemplateMaterializationResult('[' . $child->id() . ']');
            },
            static function (DiagnosticLevel $level, string $message, array $metadata) use (&$diagnostics): void {
                $diagnostics[] = compact('level', 'message', 'metadata');
            },
            new TemplateIdentity('unit-template'),
            $this->parent(),
            'classic',
        );

        self::assertSame('<div>[column-a][column-b][column-c]</div>', $result);
        self::assertSame(['column-a', 'column-b', 'column-c'], $materialized);
        self::assertSame([], $diagnostics);
    }

    public function testMaterializesDifferentSlotGroupsIntoTheirOwnMarkers(): void
    {
        $children = [
            $this->child('first', 1),
            $this->child('second', 2),
            $this->child('third', 1),
        ];
        $diagnostics = [];

        $result = TemplateSlotMaterializer::materialize(
            '@slot_2|@slot_1',
            $children,
            static fn (TemplateNode $child): TemplateMaterializationResult => new TemplateMaterializationResult($child->id()),
            static function (DiagnosticLevel $level, string $message, array $metadata) use (&$diagnostics): void {
                $diagnostics[] = compact('level', 'message', 'metadata');
            },
            new TemplateIdentity('unit-template'),
            $this->parent(),
            'classic',
        );

        self::assertSame('second|firstthird', $result);
        self::assertSame([], $diagnostics);
    }

    public function testReportsMissingSlotOnceForTheWholeChildGroup(): void
    {
        $children = [
            $this->child('column-a', 3),
            $this->child('column-b', 3),
        ];
        $materialized = [];
        $diagnostics = [];

        $result = TemplateSlotMaterializer::materialize(
            '<div></div>',
            $children,
            static function (TemplateNode $child) use (&$materialized): TemplateMaterializationResult {
                $materialized[] = $child->id();

                return new TemplateMaterializationResult($child->id());
            },
            static function (DiagnosticLevel $level, string $message, array $metadata) use (&$diagnostics): void {
                $diagnostics[] = compact('level', 'message', 'metadata');
            },
            new TemplateIdentity('unit-template'),
            $this->parent(),
            'classic',
        );

        self::assertSame('<div></div>', $result);
        self::assertSame([], $materialized);
        self::assertCount(1, $diagnostics);
        self::assertSame(3, $diagnostics[0]['metadata']['slot']);
        self::assertSame(
            ['column-a', 'column-b'],
            array_column($diagnostics[0]['metadata']['children'], 'id'),
        );
    }

    public function testRejectsRepeatedResourceMarkerWithoutDuplicatingChildren(): void
    {
        $children = [$this->child('column-a', 1)];
        $materialized = [];
        $diagnostics = [];

        $result = TemplateSlotMaterializer::materialize(
            '@slot_1|@slot_1',
            $children,
            static function (TemplateNode $child) use (&$materialized): TemplateMaterializationResult {
                $materialized[] = $child->id();

                return new TemplateMaterializationResult($child->id());
            },
            static function (DiagnosticLevel $level, string $message, array $metadata) use (&$diagnostics): void {
                $diagnostics[] = compact('level', 'message', 'metadata');
            },
            new TemplateIdentity('unit-template'),
            $this->parent(),
            'block',
        );

        self::assertSame('|', $result);
        self::assertSame([], $materialized);
        self::assertCount(1, $diagnostics);
        self::assertStringContainsString('more than once', $diagnostics[0]['message']);
        self::assertSame('block', $diagnostics[0]['metadata']['architecture']);
    }

    public function testStrictModeDiagnosesAndRemovesUnusedResourceSlots(): void
    {
        $diagnostics = [];

        $result = TemplateSlotMaterializer::materialize(
            '<main>@slot_2</main>',
            [],
            static fn (TemplateNode $child): TemplateMaterializationResult => new TemplateMaterializationResult($child->id()),
            static function (DiagnosticLevel $level, string $message, array $metadata) use (&$diagnostics): void {
                $diagnostics[] = compact('level', 'message', 'metadata');
            },
            new TemplateIdentity('unit-template'),
            $this->parent(),
            'classic',
        );

        self::assertSame('<main></main>', $result);
        self::assertCount(1, $diagnostics);
        self::assertStringContainsString('unused slot', $diagnostics[0]['message']);
    }

    public function testSoftModeRemovesUnusedResourceSlotsWithoutDiagnostics(): void
    {
        $diagnostics = [];

        $result = TemplateSlotMaterializer::materialize(
            '<main>@slot_2</main>',
            [],
            static fn (TemplateNode $child): TemplateMaterializationResult => new TemplateMaterializationResult($child->id()),
            static function (DiagnosticLevel $level, string $message, array $metadata) use (&$diagnostics): void {
                $diagnostics[] = compact('level', 'message', 'metadata');
            },
            new TemplateIdentity('unit-template'),
            $this->parent(),
            'classic',
            false,
        );

        self::assertSame('<main></main>', $result);
        self::assertSame([], $diagnostics);
    }

    public function testSoftModeStillDiagnosesChildrenWithoutAssignedSlots(): void
    {
        $diagnostics = [];

        $result = TemplateSlotMaterializer::materialize(
            '@slot_1',
            [$this->child('unassigned', null)],
            static fn (TemplateNode $child): TemplateMaterializationResult => new TemplateMaterializationResult($child->id()),
            static function (DiagnosticLevel $level, string $message, array $metadata) use (&$diagnostics): void {
                $diagnostics[] = compact('level', 'message', 'metadata');
            },
            new TemplateIdentity('unit-template'),
            $this->parent(),
            'classic',
            false,
        );

        self::assertSame('', $result);
        self::assertCount(1, $diagnostics);
        self::assertSame(DiagnosticLevel::ERROR, $diagnostics[0]['level']);
        self::assertSame('unassigned', $diagnostics[0]['metadata']['child']['id']);
    }

    public function testDiagnosesChildrenWithoutAssignedSlots(): void
    {
        $diagnostics = [];

        $result = TemplateSlotMaterializer::materialize(
            '@slot_1',
            [$this->child('unassigned', null)],
            static fn (TemplateNode $child): TemplateMaterializationResult => new TemplateMaterializationResult($child->id()),
            static function (DiagnosticLevel $level, string $message, array $metadata) use (&$diagnostics): void {
                $diagnostics[] = compact('level', 'message', 'metadata');
            },
            new TemplateIdentity('unit-template'),
            $this->parent(),
            'classic',
        );

        self::assertSame('', $result);
        self::assertCount(2, $diagnostics);
        self::assertSame('unassigned', $diagnostics[0]['metadata']['child']['id']);
        self::assertStringContainsString('unused slot', $diagnostics[1]['message']);
    }

    private function child(string $id, ?int $slot): TemplateNode
    {
        return new TemplateNode(
            id: $id,
            nodeId: $id,
            compositionId: null,
            type: new TemplateNodeType('test'),
            resource: null,
            function: null,
            rendering: Rendering::Inline,
            slot: $slot,
        );
    }

    private function parent(): TemplateNode
    {
        return new TemplateNode(
            id: 'parent',
            nodeId: null,
            compositionId: 'parent',
            type: new TemplateNodeType('test'),
            resource: null,
            function: null,
            rendering: Rendering::Template,
            slot: null,
        );
    }
}
