<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class PresentationalHints
{
    private const SIZED = ['table', 'td', 'th', 'img', 'hr'];

    /** @return array<string,string> */
    public static function of(Node $node): array
    {
        return $node->attributes === [] && $node->tag !== 'td' && $node->tag !== 'th'
            ? []
            : self::colors($node) + self::alignment($node) + self::dimensions($node) + self::tableSpacing($node) + self::cellBox($node);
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
    private static function tableSpacing(Node $node): array
    {
        $spacing = $node->tag === 'table' ? $node->attribute('cellspacing') : null;

        return $spacing === null ? [] : ['border-spacing' => (int) $spacing . 'px'];
    }

    /** @return array<string,string> */
    private static function cellBox(Node $node): array
    {
        $table = $node->tag === 'td' || $node->tag === 'th' ? $node->closest('table') : null;
        $padding = $table?->attribute('cellpadding');
        $hasBorder = (int) $table?->attribute('border') !== 0;

        return ($padding === null ? [] : ['padding' => (int) $padding . 'px'])
            + ($hasBorder ? ['border' => '1px solid #888'] : []);
    }
}
