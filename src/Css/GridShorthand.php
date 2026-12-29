<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class GridShorthand
{
    private const IDENTIFIER = '/^(?!span\b|auto$)[a-z_-][\w-]*$/i';

    /** @return array<string,string> */
    public static function expand(string $property, string $value): array
    {
        return match ($property) {
            'grid-area' => self::expandArea($value),
            'grid-column', 'grid-row' => self::expandLines($property, $value),
            'grid-template' => self::expandTemplate($value),
            default => self::expandGrid($value),
        };
    }

    /** @return array<string,string> */
    private static function expandArea(string $value): array
    {
        $lines = Splitter::split($value, '/');
        $rowStart = $lines[0] ?? 'auto';
        $columnStart = $lines[1] ?? self::implied($rowStart);

        return [
            'grid-row-start' => $rowStart,
            'grid-column-start' => $columnStart,
            'grid-row-end' => $lines[2] ?? self::implied($rowStart),
            'grid-column-end' => $lines[3] ?? self::implied($columnStart),
        ];
    }

    private static function implied(string $line): string
    {
        return preg_match(self::IDENTIFIER, $line) ? $line : 'auto';
    }

    /** @return array<string,string> */
    private static function expandLines(string $property, string $value): array
    {
        $lines = Splitter::split($value, '/');
        $start = $lines[0] ?? 'auto';

        return ["$property-start" => $start, "$property-end" => $lines[1] ?? self::implied($start)];
    }

    /** @return array<string,string> */
    private static function expandTemplate(string $value): array
    {
        if ($value === 'none') {
            return ['grid-template-rows' => 'none', 'grid-template-columns' => 'none', 'grid-template-areas' => 'none'];
        }
        [$rows, $columns] = Splitter::split($value, '/') + ['none', 'none'];
        if (strpbrk($rows, '"\'') === false) {
            return ['grid-template-rows' => $rows, 'grid-template-columns' => $columns, 'grid-template-areas' => 'none'];
        }
        $areas = $sizes = [];
        foreach (Splitter::split($rows, ' ') as $part) {
            if ($part[0] === '"' || $part[0] === "'") {
                $areas[] = $part;
                $sizes[] = 'auto';
            } elseif ($part[0] !== '[' && $sizes !== []) {
                $sizes[count($sizes) - 1] = $part;
            }
        }

        return ['grid-template-rows' => implode(' ', $sizes), 'grid-template-columns' => $columns, 'grid-template-areas' => implode(' ', $areas)];
    }

    /** @return array<string,string> */
    private static function expandGrid(string $value): array
    {
        $automatic = ['grid-auto-flow' => 'row', 'grid-auto-rows' => 'auto', 'grid-auto-columns' => 'auto'];
        if (!str_contains($value, 'auto-flow')) {
            return self::expandTemplate($value) + $automatic;
        }
        [$rows, $columns] = Splitter::split($value, '/') + ['none', 'none'];
        $isRowFlow = str_contains($rows, 'auto-flow');
        $flow = $isRowFlow ? $rows : $columns;
        $sizes = trim(preg_replace('/\b(?:auto-flow|dense)\b/', '', $flow)) ?: 'auto';

        return [
            'grid-template-rows' => $isRowFlow ? 'none' : $rows,
            'grid-template-columns' => $isRowFlow ? $columns : 'none',
            'grid-template-areas' => 'none',
            'grid-auto-flow' => ($isRowFlow ? 'row' : 'column') . (str_contains($flow, 'dense') ? ' dense' : ''),
            'grid-auto-rows' => $isRowFlow ? $sizes : 'auto',
            'grid-auto-columns' => $isRowFlow ? 'auto' : $sizes,
        ];
    }
}
