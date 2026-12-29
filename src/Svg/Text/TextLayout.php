<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Graphics\Font;

final class TextLayout
{
    private const ANCHOR_SHARES = ['middle' => 0.5, 'end' => 1.0];

    /**
     * @param list<Character> $characters
     * @param list<array{int,int,float,bool}> $lengths
     */
    public static function arrange(array $characters, array $lengths): void
    {
        self::measure($characters);
        foreach ($lengths as [$start, $end, $length, $stretches]) {
            self::fitLength(array_slice($characters, $start, $end - $start), $length, $stretches);
        }
        $x = $y = 0.0;
        $chunk = [];
        foreach ($characters as $character) {
            if ($chunk !== [] && $character->startsChunk()) {
                self::anchor($chunk);
                $chunk = [];
            }
            if ($character->trackStart !== null) {
                $x = $character->trackStart + ($character->absoluteX ?? 0.0);
                $y = 0.0;
            } else {
                $x = $character->absoluteX ?? $x;
            }
            $x += $character->offsetX;
            $y = ($character->track === null ? $character->absoluteY ?? $y : $y) + $character->offsetY;
            $character->x = $x;
            $character->y = $y;
            $x += $character->advance;
            $chunk[] = $character;
        }
        self::anchor($chunk);
        foreach ($characters as $character) {
            $character->y += $character->style->baselineOffset;
            if ($character->track !== null) {
                self::follow($character, $character->track);
            }
        }
    }

    /** @param list<Character> $characters */
    private static function measure(array $characters): void
    {
        $previous = null;
        $previousCodepoint = 0;
        foreach ($characters as $character) {
            $style = $character->style;
            $codepoints = Font::chars($character->text);
            $character->advance = $style->font->width($character->text, $style->size) + $style->letterSpacing + ($character->text === ' ' ? $style->wordSpacing : 0.0);
            if ($previous !== null && $character->absoluteX === null && $previous->style->font === $style->font && $previous->style->size === $style->size) {
                $previous->advance += $style->font->kerning($previousCodepoint, $codepoints[0], $style->size);
            }
            $previous = $character;
            $previousCodepoint = array_last($codepoints);
        }
    }

    /** @param list<Character> $characters */
    private static function fitLength(array $characters, float $length, bool $stretches): void
    {
        $natural = array_sum(array_map(static fn(Character $character) => $character->advance, $characters));
        $gaps = count($characters) - 1;
        if ($natural <= 0 || $length <= 0) {
            return;
        }
        foreach ($characters as $index => $character) {
            if ($stretches) {
                $character->stretch *= $length / $natural;
                $character->advance *= $length / $natural;
            } elseif ($index < $gaps) {
                $character->advance += ($length - $natural) / $gaps;
            }
        }
    }

    /** @param list<Character> $chunk */
    private static function anchor(array $chunk): void
    {
        $share = $chunk === [] ? 0.0 : self::ANCHOR_SHARES[$chunk[0]->style->anchor] ?? 0.0;
        if ($share === 0.0) {
            return;
        }
        $last = array_last($chunk);
        $shift = ($last->x + $last->advance - $chunk[0]->x + $chunk[0]->offsetX) * $share;
        foreach ($chunk as $character) {
            $character->x -= $shift;
        }
    }

    private static function follow(Character $character, PathTrack $track): void
    {
        $half = $character->advance / 2;
        $point = $track->at($character->x + $half);
        if ($point === null) {
            $character->isHidden = true;

            return;
        }
        [$x, $y, $dx, $dy] = $point;
        $character->x = $x - $half * $dx - $character->y * $dy;
        $character->y = $y - $half * $dy + $character->y * $dx;
        $character->rotation += rad2deg(atan2($dy, $dx));
    }
}
