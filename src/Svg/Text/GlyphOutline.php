<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Graphics\Font;
use Phpromium\Svg\Matrix;
use Phpromium\Svg\PathBuilder;
use Phpromium\Svg\Subpath;

final class GlyphOutline
{
    /** @return list<Subpath> outline of a character in pixels of the drawing */
    public static function of(Character $character, Matrix $matrix): array
    {
        $style = $character->style;
        $placed = $character->placement($matrix);
        $size = $style->size;
        $subpaths = [];
        $x = 0.0;
        foreach (Font::chars($character->text) as $codepoint) {
            $builder = new PathBuilder($placed->multiply(new Matrix($size * $character->stretch, 0, 0, -$size, $x * $character->stretch, 0)));
            foreach ($style->font->contours($codepoint) as $contour) {
                self::addContour($builder, $contour);
            }
            array_push($subpaths, ...$builder->finish());
            $x += $style->font->advance($codepoint, $size);
        }

        return $subpaths;
    }

    /** @param list<array{float,float,bool}> $contour */
    private static function addContour(PathBuilder $builder, array $contour): void
    {
        $count = count($contour);
        if ($count < 2) {
            return;
        }
        $first = array_find_key($contour, static fn(array $point) => $point[2]);
        if ($first === null) {
            $contour[] = [($contour[0][0] + $contour[$count - 1][0]) / 2, ($contour[0][1] + $contour[$count - 1][1]) / 2, true];
            $first = $count++;
        }
        [$startX, $startY] = $contour[$first];
        $builder->moveTo($startX, $startY);
        $control = null;
        for ($step = 1; $step <= $count; $step++) {
            [$x, $y, $isOnCurve] = $contour[($first + $step) % $count];
            if ($control !== null) {
                [$controlX, $controlY] = $control;
                $isOnCurve ? $builder->quadraticTo($controlX, $controlY, $x, $y) : $builder->quadraticTo($controlX, $controlY, ($controlX + $x) / 2, ($controlY + $y) / 2);
            } elseif ($isOnCurve) {
                $builder->lineTo($x, $y);
            }
            $control = $isOnCurve ? null : [$x, $y];
        }
        $builder->close();
    }
}
