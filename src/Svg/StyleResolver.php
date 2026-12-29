<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Css\Declaration;
use Phpromium\Css\Splitter;
use Phpromium\Dom\Node;

final class StyleResolver
{
    private const INHERITED = [
        'fill' => 'black',
        'fill-rule' => 'nonzero',
        'fill-opacity' => '1',
        'clip-rule' => 'nonzero',
        'stroke' => 'none',
        'stroke-width' => '1',
        'stroke-opacity' => '1',
        'stroke-linecap' => 'butt',
        'stroke-linejoin' => 'miter',
        'stroke-miterlimit' => '4',
        'stroke-dasharray' => 'none',
        'stroke-dashoffset' => '0',
        'visibility' => 'visible',
        'color' => 'black',
    ];
    private const INDIVIDUAL = ['opacity', 'clip-path', 'mask', 'transform', 'display', 'stop-color', 'stop-opacity'];

    /** @return array<string,string> */
    public static function inheritedByRoot(Node $svg): array
    {
        $style = [];
        for ($node = $svg->parent; $node !== null; $node = $node->parent) {
            $style += array_intersect_key($node->style, self::INHERITED);
        }

        return $style + self::INHERITED;
    }

    /**
     * @param array<string,string> $inherited
     * @return array<string,string>
     */
    public static function resolve(Node $node, array $inherited): array
    {
        $style = $inherited;
        $declarations = $node->style === [] ? self::inlineStyle($node) : $node->style;
        $parentDeclarations = $node->style === [] ? [] : $node->parent->style ?? [];
        foreach ([...array_keys(self::INHERITED), ...self::INDIVIDUAL] as $property) {
            $declared = $declarations[$property] ?? null;
            $attribute = $node->attribute($property);
            if ($declared !== null && ($attribute === null || $declared !== ($parentDeclarations[$property] ?? null))) {
                $style[$property] = (string) $declared;
            } elseif ($attribute !== null && $attribute !== 'inherit') {
                $style[$property] = $attribute;
            } elseif (!isset(self::INHERITED[$property])) {
                unset($style[$property]);
            }
        }

        return $style;
    }

    /** @return array<string,string> */
    private static function inlineStyle(Node $node): array
    {
        $source = $node->attribute('style');

        return $source === null ? [] : array_map(static fn(Declaration $declaration) => $declaration->value, Declaration::parseBlock($source));
    }

    /** @param array<string,string> $style */
    public static function stroke(array $style, float $scale, float $diagonal): ?StrokeStyle
    {
        $width = Numbers::length($style['stroke-width'], $diagonal, 1.0) * $scale;
        if ($width <= 0) {
            return null;
        }
        $dashes = $style['stroke-dasharray'] === 'none' ? [] : Splitter::split(str_replace(',', ' ', $style['stroke-dasharray']), ' ');

        return new StrokeStyle(
            $width,
            $style['stroke-linecap'],
            $style['stroke-linejoin'],
            (float) $style['stroke-miterlimit'],
            array_map(static fn(string $length) => Numbers::length($length, $diagonal) * $scale, $dashes),
            Numbers::length($style['stroke-dashoffset'], $diagonal) * $scale,
        );
    }
}
