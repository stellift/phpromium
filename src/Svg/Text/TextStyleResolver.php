<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Css\FontProperties;
use Phpromium\Css\Length;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Svg\StyleResolver;
use WeakMap;

final class TextStyleResolver
{
    private const DEFAULTS = [
        'font-size' => 16.0,
        'font-family' => 'serif',
        'font-families' => 'serif',
        'font-weight' => '400',
        'font-style' => 'normal',
        'font-stretch' => 'normal',
        'font-variation-settings' => 'normal',
        'font-kerning' => 'auto',
        'font-optical-sizing' => 'auto',
        'letter-spacing' => 'normal',
        'word-spacing' => 'normal',
        'text-anchor' => 'start',
        'dominant-baseline' => 'auto',
        'white-space' => 'normal',
        'direction' => 'ltr',
    ];
    private const FLIPPED_ANCHORS = ['start' => 'end', 'end' => 'start'];
    private const DECORATIONS = ['underline', 'overline', 'line-through'];
    private const SPACE_KEEPERS = ['pre', 'pre-wrap', 'break-spaces'];

    /** @var WeakMap<Node,array<string,mixed>> */
    private WeakMap $resolved;

    public function __construct(private readonly Node $svg)
    {
        $this->resolved = new WeakMap();
    }

    /** @param array<string,string> $paint */
    public function ofText(Node $text, array $paint): TextStyle
    {
        return $this->create($text, $paint, 0.0, $this->inheritedDecoration($text));
    }

    public function ofSpan(Node $span, TextStyle $parent): TextStyle
    {
        return $this->create(
            $span,
            StyleResolver::resolve($span, $parent->paint),
            $parent->baselineOffset - $this->baselineOf($span, $parent),
            trim($parent->decoration . ' ' . self::decorationOf($span)),
        );
    }

    /** @param array<string,string> $paint */
    private function create(Node $node, array $paint, float $baselineOffset, string $decoration): TextStyle
    {
        $style = $this->resolve($node);
        $size = $style['font-size'];
        $font = Font::pick($style);
        $anchor = $style['text-anchor'];
        $isText = strtolower($node->tag) === 'text';

        return new TextStyle(
            $paint,
            $font,
            $size,
            self::length($style['letter-spacing'], $size, $size),
            self::length($style['word-spacing'], $size, $size),
            $style['direction'] === 'rtl' ? self::FLIPPED_ANCHORS[$anchor] ?? $anchor : $anchor,
            $isText ? Baseline::offset($style['dominant-baseline'], $font, $size) : $baselineOffset,
            in_array($style['white-space'], self::SPACE_KEEPERS, true),
            $decoration,
        );
    }

    private function baselineOf(Node $span, TextStyle $parent): float
    {
        $alignment = $this->declared($span, 'alignment-baseline');
        $ownBaseline = $this->declared($span, 'dominant-baseline');
        $style = $this->resolve($span);
        $font = Font::pick($style);
        $size = $style['font-size'];
        $offset = $alignment ?? $ownBaseline;

        return Baseline::shift($this->declared($span, 'baseline-shift') ?? '', $parent->font, $size)
            - ($offset === null ? 0.0 : Baseline::offset($offset, $font, $size))
            + ($alignment === null && $ownBaseline !== null ? $parent->baselineOffset : 0.0);
    }

    private function inheritedDecoration(Node $text): string
    {
        $decorations = [];
        for ($node = $text; $node !== null && $node !== $this->svg; $node = $node->parent) {
            $decorations[] = self::decorationOf($node);
        }

        return trim(implode(' ', $decorations));
    }

    private static function decorationOf(Node $node): string
    {
        $declared = implode(' ', [$node->style['text-decoration'] ?? '', $node->style['text-decoration-line'] ?? '', $node->attribute('text-decoration') ?? '']);

        return implode(' ', array_intersect(self::DECORATIONS, preg_split('/\s+/', strtolower($declared))));
    }

    private function declared(Node $node, string $property): ?string
    {
        return $node->style[$property] ?? $node->attribute($property);
    }

    /** @return array<string,mixed> */
    private function resolve(Node $node): array
    {
        return $this->resolved[$node] ??= $this->compute($node);
    }

    /** @return array<string,mixed> */
    private function compute(Node $node): array
    {
        $isRoot = $node === $this->svg || $node->parent === null;
        $parentDeclarations = $node->parent?->style ?: self::DEFAULTS;
        $inherited = $isRoot ? array_intersect_key($node->parent?->style ?? [], self::DEFAULTS) + self::DEFAULTS : $this->resolve($node->parent);
        $style = $inherited;
        $declarations = $node->style ?: StyleResolver::inlineStyle($node);
        foreach (self::DEFAULTS as $property => $_) {
            $declared = $declarations[$property] ?? null;
            if ($declared !== null && $declared !== ($parentDeclarations[$property] ?? null)) {
                $style[$property] = $declared;
                continue;
            }
            $attribute = $property === 'font-families' || $property === 'white-space' ? null : $node->attribute($property);
            if ($attribute === null || $attribute === 'inherit') {
                continue;
            }
            $style = match ($property) {
                'font-family' => FontProperties::expandFamily($attribute) + $style,
                'font-weight' => ['font-weight' => FontProperties::computeWeight($attribute, (string) $inherited['font-weight'])] + $style,
                default => [$property => $attribute] + $style,
            };
        }
        if (!is_float($style['font-size'])) {
            $style['font-size'] = self::fontSize((string) $style['font-size'], $inherited['font-size']);
        }
        if (($node->attribute('xml:space') ?? '') !== '') {
            $style['white-space'] = $node->attribute('xml:space') === 'preserve' ? 'pre' : 'normal';
        }

        return $style;
    }

    private static function fontSize(string $value, float $parentSize): float
    {
        return is_numeric($value)
            ? max(0.0, (float) $value)
            : max(0.0, Length::resolve($value, $parentSize, $parentSize) ?? FontProperties::computeSize($value, $parentSize) ?? $parentSize);
    }

    public static function length(string|float $value, float $fontSize, float $percentageBase): float
    {
        return is_numeric($value) ? (float) $value : Length::resolve($value, $fontSize, $percentageBase) ?? 0.0;
    }
}
