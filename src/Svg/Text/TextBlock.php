<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Svg\Matrix;
use Phpromium\Svg\Subpath;

final class TextBlock
{
    /** @param list<Character> $characters */
    private function __construct(private readonly array $characters) {}

    public static function arrange(CharacterCollector $collector): self
    {
        TextLayout::arrange($collector->characters, $collector->lengths);

        return new self(array_values(array_filter($collector->characters, static fn(Character $character) => !$character->isHidden)));
    }

    /** @return list<non-empty-list<Character>> neighbours that share a style */
    public function groups(): array
    {
        $groups = [];
        $style = null;
        foreach ($this->characters as $character) {
            if ($character->style !== $style) {
                $groups[] = [];
                $style = $character->style;
            }
            $groups[array_key_last($groups)][] = $character;
        }

        return $groups;
    }

    /** @return list<Subpath> */
    public function outline(Matrix $matrix): array
    {
        return self::outlineOf($this->characters, $matrix);
    }

    /**
     * @param list<Character> $characters
     * @return list<Subpath>
     */
    public static function outlineOf(array $characters, Matrix $matrix): array
    {
        return array_merge(...array_map(static fn(Character $character) => GlyphOutline::of($character, $matrix), $characters));
    }

    /** @return list<list<array{float,float}>> cells of the characters in pixels of the drawing */
    public function cells(Matrix $matrix): array
    {
        return array_map(static fn(Character $character) => self::cell($character, $matrix), $this->characters);
    }

    /** @return list<array{float,float}> */
    private static function cell(Character $character, Matrix $matrix): array
    {
        $style = $character->style;

        return self::strip($character, $matrix, -round($style->font->ascent * $style->size), round($style->font->descent * $style->size));
    }

    /**
     * @param list<Character> $characters
     * @return list<Subpath> lines under, over and through the characters
     */
    public static function decoration(array $characters, Matrix $matrix): array
    {
        $lines = [];
        foreach ($characters as $character) {
            $style = $character->style;
            $thickness = max(1.0, $style->size / 16);
            foreach ($style->decoration === '' ? [] : array_unique(explode(' ', $style->decoration)) as $line) {
                $top = match ($line) {
                    'overline' => -$style->font->ascent * $style->size,
                    'line-through' => -$style->font->ascent * $style->size / 3 - $thickness / 2,
                    default => $thickness,
                };
                $lines[] = new Subpath(self::strip($character, $matrix, $top, $top + $thickness), true);
            }
        }

        return $lines;
    }

    /** @return list<array{float,float}> */
    private static function strip(Character $character, Matrix $matrix, float $top, float $bottom): array
    {
        $placed = $character->placement($matrix);

        return [$placed->apply(0, $top), $placed->apply($character->advance, $top), $placed->apply($character->advance, $bottom), $placed->apply(0, $bottom)];
    }
}
