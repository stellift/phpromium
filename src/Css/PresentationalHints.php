<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class PresentationalHints
{
    private const ATTRIBUTES = ['bgcolor' => true, 'color' => true, 'align' => true, 'width' => true, 'height' => true, 'cellspacing' => true, 'border' => true, 'frameborder' => true, 'size' => true, 'noshade' => true];
    private const BLOCK_ALIGNERS = ['div', 'p', 'td', 'th', 'tr', 'tbody', 'thead', 'tfoot'];
    private const BLOCK_ALIGNMENTS = ['left' => '-webkit-left', 'center' => '-webkit-center', 'middle' => '-webkit-center', 'right' => '-webkit-right'];
    private const BORDER_COLOR = 'light-dark(#000, #fff)';
    private const RULE_BORDERS = 2;
    private const SIZED = ['table', 'col', 'colgroup', 'td', 'th', 'img', 'hr', 'svg', 'video', 'iframe', 'embed', 'object'];

    public static function mayApplyTo(Node $node): bool
    {
        return $node->tag === 'td' || $node->tag === 'th' || array_intersect_key($node->attributes, self::ATTRIBUTES) !== [];
    }

    /** @return array<string,string> */
    public static function of(Node $node): array
    {
        if ($node->tag === 'hr') {
            return self::rule($node) + self::dimensions($node);
        }

        return self::colors($node) + self::alignment($node) + self::dimensions($node) + self::tableSpacing($node) + self::cellBox($node) + self::frameBorder($node);
    }

    /** @return array<string,string> */
    private static function colors(Node $node): array
    {
        $background = $node->attribute('bgcolor');
        $color = $node->tag === 'font' ? $node->attribute('color') : null;

        return ($background === null ? [] : ['background-color' => $background])
            + ($color === null ? [] : ['color' => $color]);
    }

    /** @return array<string,string> */
    private static function rule(Node $node): array
    {
        $color = $node->attribute('color');
        $size = $node->attribute('size');
        $margins = ['left' => ['margin-left' => '0'], 'right' => ['margin-right' => '0']][strtolower($node->attribute('align') ?? '')] ?? [];
        $border = $color === null && $node->attribute('noshade') === null ? [] : ['border-style' => 'solid', 'border-color' => $color ?? 'gray', 'background-color' => $color ?? 'gray'];

        return $margins + $border + match (true) {
            !is_numeric($size) => [],
            (int) $size <= 1 => ['border-bottom-width' => '0'],
            default => ['height' => (int) $size - self::RULE_BORDERS . 'px'],
        };
    }

    /** @return array<string,string> */
    private static function alignment(Node $node): array
    {
        $alignment = $node->attribute('align');
        if ($alignment === null) {
            return [];
        }
        $alignment = strtolower($alignment);
        if ($node->tag === 'table' && $alignment === 'center') {
            return ['margin' => '0 auto'];
        }

        if (in_array($node->tag, self::BLOCK_ALIGNERS, true)) {
            return ['text-align' => self::BLOCK_ALIGNMENTS[$alignment] ?? $alignment];
        }

        return [$node->tag === 'img' || $node->tag === 'table' ? 'float' : 'text-align' => $alignment];
    }

    /** @return array<string,string> */
    private static function dimensions(Node $node): array
    {
        $hints = [];
        foreach (in_array($node->tag, self::SIZED, true) ? ['width', 'height'] : [] as $dimension) {
            if (preg_match('/^\s*(\d+(?:\.\d+)?)(%?)/', $node->attribute($dimension) ?? '', $match)) {
                $hints[$dimension] = $match[1] . ($match[2] ?: 'px');
            }
        }

        return $hints;
    }

    /** @return array<string,string> */
    private static function frameBorder(Node $node): array
    {
        $border = $node->tag === 'iframe' ? $node->attribute('frameborder') : null;

        return $border === null || (int) $border > 0 || strtolower($border) === 'yes' ? [] : ['border' => '0'];
    }

    /** @return array<string,string> */
    private static function tableSpacing(Node $node): array
    {
        if ($node->tag !== 'table') {
            return [];
        }
        $spacing = $node->attribute('cellspacing');
        $border = $node->attribute('border');
        $width = is_numeric($border) ? (int) $border : 1;

        return ($spacing === null ? [] : ['border-spacing' => (int) $spacing . 'px'])
            + ($border === null || $width <= 0 ? [] : ['border' => $width . 'px outset ' . self::BORDER_COLOR]);
    }

    /** @return array<string,string> */
    private static function cellBox(Node $node): array
    {
        $table = $node->tag === 'td' || $node->tag === 'th' ? $node->closest('table') : null;
        $padding = $table?->attribute('cellpadding');
        $border = $table?->attribute('border');
        $hasBorder = $border !== null && (!is_numeric($border) || (int) $border > 0);

        return ($padding === null ? [] : ['padding' => (int) $padding . 'px'])
            + ($node->attribute('nowrap') === null || $table === null ? [] : ['white-space' => 'nowrap'])
            + ($hasBorder ? ['border' => '1px inset ' . self::BORDER_COLOR] : []);
    }
}
