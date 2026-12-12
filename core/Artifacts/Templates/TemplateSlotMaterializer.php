<?php

declare(strict_types=1);

namespace Rombt\ThemeCore\Artifacts\Templates;

use Rombt\ThemeCore\Infrastructure\Diagnostics\DiagnosticLevel;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\TemplateNode;
use Rombt\ThemeCore\ThemeIR\Domains\Templates\ValueObjects\TemplateIdentity;

final class TemplateSlotMaterializer
{
    /**
     * @param list<TemplateNode> $children
     * @param callable(TemplateNode): TemplateMaterializationResult $materializeChild
     * @param callable(DiagnosticLevel, string, array<string, mixed>): void $diagnose
     */
    public static function materialize(
        string $content,
        array $children,
        callable $materializeChild,
        callable $diagnose,
        TemplateIdentity $templateIdentity,
        TemplateNode $parent,
        string $architecture,
        bool $strict = true,
    ): string {
        /** @var array<int, list<TemplateNode>> $groups */
        $groups = [];

        foreach ($children as $child) {
            $slot = $child->slot();

            if ($slot === null) {
                $diagnose(
                    DiagnosticLevel::ERROR,
                    'Template child cannot be materialized because no slot is assigned.',
                    [
                        'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                        'parent' => TemplateDiagnosticData::node($parent),
                        'child' => TemplateDiagnosticData::node($child),
                        'slot' => null,
                        'architecture' => $architecture,
                    ],
                );

                continue;
            }

            $groups[$slot][] = $child;
        }

        /** @var array<int, int> $markerCounts */
        $markerCounts = [];

        if (preg_match_all('/@slot_(\d+)(?!\d)/', $content, $matches) !== false) {
            foreach ($matches[1] as $slot) {
                $markerCounts[(int) $slot] = ($markerCounts[(int) $slot] ?? 0) + 1;
            }
        }

        foreach ($markerCounts as $slot => $markerCount) {
            if ($markerCount < 2) {
                continue;
            }

            $diagnose(
                DiagnosticLevel::ERROR,
                sprintf(
                    'Template Resource declares slot "@slot_%s" more than once.',
                    $slot,
                ),
                [
                    'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                    'parent' => TemplateDiagnosticData::node($parent),
                    'slot' => $slot,
                    'marker_count' => $markerCount,
                    'children' => array_map(
                        static fn (TemplateNode $child): array => TemplateDiagnosticData::node($child),
                        $groups[$slot] ?? [],
                    ),
                    'architecture' => $architecture,
                ],
            );
        }

        foreach ($groups as $slot => $group) {
            $markerCount = $markerCounts[$slot] ?? 0;
            $placeholder = '@slot_' . $slot;
            $childrenData = array_map(
                static fn (TemplateNode $child): array => TemplateDiagnosticData::node($child),
                $group,
            );

            if ($markerCount === 0) {
                $diagnose(
                    DiagnosticLevel::ERROR,
                    sprintf(
                        'Template children assigned to slot "%s" cannot be materialized because the Resource does not declare that slot.',
                        $placeholder,
                    ),
                    [
                        'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                        'parent' => TemplateDiagnosticData::node($parent),
                        'slot' => $slot,
                        'children' => $childrenData,
                        'architecture' => $architecture,
                    ],
                );

                continue;
            }

            if ($markerCount > 1) {
                continue;
            }

            $groupContent = '';

            foreach ($group as $child) {
                $groupContent .= $materializeChild($child)->content();
            }

            $content = preg_replace_callback(
                '/@slot_' . preg_quote((string) $slot, '/') . '(?!\d)/',
                static fn (): string => $groupContent,
                $content,
                1,
            ) ?? $content;
        }

        foreach ($markerCounts as $slot => $markerCount) {
            if (!$strict || isset($groups[$slot])) {
                continue;
            }

            $diagnose(
                DiagnosticLevel::ERROR,
                sprintf(
                    'Template Resource contains unused slot "@slot_%s".',
                    $slot,
                ),
                [
                    'template' => TemplateDiagnosticData::templateIdentity($templateIdentity),
                    'parent' => TemplateDiagnosticData::node($parent),
                    'slot' => $slot,
                    'marker_count' => $markerCount,
                    'architecture' => $architecture,
                ],
            );
        }

        return preg_replace(
            '/@slot_\d+(?!\d)/',
            '',
            $content,
        ) ?? $content;
    }
}
