<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Graphics\Font;
use Phpromium\Svg\Matrix;

final class TextRunBuilder
{
    private const EPSILON = 1e-4;
    private const TOLERANCE = 0.02;
    private const MAX_SIZE = 200.0;

    /** @param non-empty-list<Character> $characters */
    public static function accepts(Matrix $matrix, array $characters): bool
    {
        return $matrix->a > 0
            && abs($matrix->b) < self::EPSILON
            && abs($matrix->c) < self::EPSILON
            && abs($matrix->a - $matrix->d) < self::EPSILON * $matrix->a
            && $characters[0]->style->size * $matrix->a <= self::MAX_SIZE
            && array_all($characters, static fn(Character $character) => $character->rotation === 0.0 && $character->stretch === 1.0);
    }

    /**
     * @param non-empty-list<Character> $characters of one style, neither rotated nor stretched
     * @param array{int,int,int,float} $color
     * @return list<TextRun>
     */
    public static function build(array $characters, Matrix $matrix, array $color): array
    {
        $runs = [];
        $run = [];
        $expected = 0.0;
        $previous = 0;
        foreach ($characters as $character) {
            $style = $character->style;
            $codepoints = Font::chars($character->text);
            $kerning = $run === [] ? 0.0 : $style->font->kerning($previous, $codepoints[0], $style->size);
            if ($run !== [] && (abs($character->x - $expected - $kerning) * $matrix->a > self::TOLERANCE || $character->y !== $run[0]->y)) {
                $runs[] = self::create($run, $matrix, $color);
                $run = [];
            }
            $run[] = $character;
            $expected = $character->x + $style->font->width($character->text, $style->size) + $style->letterSpacing;
            $previous = array_last($codepoints);
        }
        $runs[] = self::create($run, $matrix, $color);

        return $runs;
    }

    /**
     * @param non-empty-list<Character> $characters
     * @param array{int,int,int,float} $color
     */
    private static function create(array $characters, Matrix $matrix, array $color): TextRun
    {
        [$x, $baseline] = $matrix->apply($characters[0]->x, $characters[0]->y);
        $style = $characters[0]->style;

        return new TextRun(
            implode('', array_map(static fn(Character $character) => $character->text, $characters)),
            $x,
            $baseline,
            $style->font,
            $style->size * $matrix->a,
            $style->letterSpacing * $matrix->a,
            $color,
        );
    }
}
