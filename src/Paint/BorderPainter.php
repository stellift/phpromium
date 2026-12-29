<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Graphics\RoundedRectangle;
use Phpromium\Paint\Style\BorderEdge;

final class BorderPainter
{
    private const SIDES = 4;
    private const DOUBLE_MIN_WIDTH = 3;

    public function __construct(private readonly Canvas $canvas) {}

    /** @param array{BorderEdge,BorderEdge,BorderEdge,BorderEdge} $edges */
    public function paint(RoundedRectangle $shape, array $edges): void
    {
        $scale = $this->canvas->transform->a;
        $widths = array_map(static fn(BorderEdge $edge) => $edge->width > 0 ? max(1.0, round($edge->width * $scale)) : 0.0, $edges);
        $first = array_find($edges, static fn(BorderEdge $edge) => $edge->width > 0);
        if ($first === null) {
            return;
        }
        $transform = $this->canvas->transform;
        $this->canvas->transform = new AffineTransform();
        if ($first->isSolid() && self::isUniform($edges, $first)) {
            $shape->isRounded ? $this->paintRing($shape, $widths, $first->color) : $this->paintStraight($shape, $widths, $edges);
        } elseif (!$shape->isRounded && max($widths) <= 1 && array_all($edges, static fn(BorderEdge $edge) => $edge->isSolid())) {
            $this->paintStraight($shape, $widths, $edges);
        } else {
            $this->paintSides($shape, $widths, $edges);
        }
        $this->canvas->transform = $transform;
    }

    /** @param array{BorderEdge,BorderEdge,BorderEdge,BorderEdge} $edges */
    private static function isUniform(array $edges, BorderEdge $first): bool
    {
        return array_all($edges, static fn(BorderEdge $edge) => $edge->width <= 0 || $edge->looksLike($first));
    }

    /**
     * @param list<float> $widths
     * @param array{int,int,int,float} $color
     */
    private function paintRing(RoundedRectangle $shape, array $widths, array $color): void
    {
        [$top, $right, $bottom, $left] = $widths;
        $inner = $shape->inset(...$widths);
        $outer = $this->canvas->clip;
        $bandTop = (int) min($shape->bottom, $shape->top + ceil(max($top, $shape->topBand())));
        $bandBottom = (int) max($bandTop, $shape->bottom - ceil(max($bottom, $shape->bottomBand())));
        $contours = [$shape->contour()];
        if ($inner->width() > 0 && $inner->height() > 0) {
            $contours[] = $inner->contour();
        }
        foreach ([[(int) $shape->top, $bandTop], [$bandBottom, (int) $shape->bottom]] as [$start, $end]) {
            $this->canvas->clip = $outer->intersect(new PixelBounds($outer->left, $start, $outer->right, $end));
            if (!$this->canvas->clip->isEmpty()) {
                $this->canvas->fillPath($contours, $color, true);
            }
        }
        $this->canvas->clip = $outer;
        $this->canvas->fillRect($shape->left, $bandTop, min($left, $shape->width()), $bandBottom - $bandTop, $color);
        $this->canvas->fillRect(max($shape->left + $left, $shape->right - $right), $bandTop, $right, $bandBottom - $bandTop, $color);
    }

    /**
     * @param list<float> $widths
     * @param array{BorderEdge,BorderEdge,BorderEdge,BorderEdge} $edges
     */
    private function paintStraight(RoundedRectangle $shape, array $widths, array $edges): void
    {
        [$top, $right, $bottom, $left] = $widths;
        $innerHeight = $shape->height() - $top - $bottom;
        $this->canvas->fillRect($shape->left, $shape->top, $shape->width(), $top, $edges[0]->color);
        $this->canvas->fillRect($shape->right - $right, $shape->top + $top, $right, $innerHeight, $edges[1]->color);
        $this->canvas->fillRect($shape->left, $shape->bottom - $bottom, $shape->width(), $bottom, $edges[2]->color);
        $this->canvas->fillRect($shape->left, $shape->top + $top, $left, $innerHeight, $edges[3]->color);
    }

    /**
     * @param list<float> $widths
     * @param array{BorderEdge,BorderEdge,BorderEdge,BorderEdge} $edges
     */
    private function paintSides(RoundedRectangle $shape, array $widths, array $edges): void
    {
        for ($side = 0; $side < self::SIDES; $side++) {
            $edge = $edges[$side];
            if (!$edge->isVisible()) {
                continue;
            }
            $isDarkSide = $side === 0 || $side === 3;
            $width = $widths[$side];
            match (true) {
                $edge->style === 'dashed', $edge->style === 'dotted' => $this->paintDashes($shape, $widths, $side, $edge),
                $edge->style === 'double' && $width >= self::DOUBLE_MIN_WIDTH => $this->paintDouble($shape, $widths, $side, $edge->color),
                $edge->style === 'inset', $edge->style === 'outset' => $this->paintBand($shape, $widths, $side, 0.0, 1.0, $edge->shaded($isDarkSide === ($edge->style === 'inset'))),
                ($edge->style === 'groove' || $edge->style === 'ridge') && $width > 1 => $this->paintCarved($shape, $widths, $side, $edge, $isDarkSide === ($edge->style === 'groove')),
                default => $this->paintBand($shape, $widths, $side, 0.0, 1.0, $edge->color),
            };
        }
    }

    /**
     * @param list<float> $widths
     * @param array{int,int,int,float} $color
     */
    private function paintDouble(RoundedRectangle $shape, array $widths, int $side, array $color): void
    {
        $line = round($widths[$side] / 3) / $widths[$side];
        $this->paintBand($shape, $widths, $side, 0.0, $line, $color);
        $this->paintBand($shape, $widths, $side, 1 - $line, 1.0, $color);
    }

    /** @param list<float> $widths */
    private function paintCarved(RoundedRectangle $shape, array $widths, int $side, BorderEdge $edge, bool $isOuterDark): void
    {
        $this->paintBand($shape, $widths, $side, 0.0, 0.5, $edge->shaded($isOuterDark));
        $this->paintBand($shape, $widths, $side, 0.5, 1.0, $edge->shaded(!$isOuterDark));
    }

    /**
     * @param list<float> $widths
     * @param array{int,int,int,float} $color
     */
    private function paintBand(RoundedRectangle $shape, array $widths, int $side, float $from, float $to, array $color): void
    {
        $outer = self::sideLine($shape->inset(...self::scaled($widths, $from)), $side);
        $inner = self::sideLine($shape->inset(...self::scaled($widths, $to)), $side);
        $this->canvas->fillPath([[...$outer, ...array_reverse($inner)]], $color);
    }

    /**
     * @param list<float> $widths
     * @return list<float>
     */
    private static function scaled(array $widths, float $share): array
    {
        return array_map(static fn(float $width) => $width * $share, $widths);
    }

    /** @return list<array{float,float}> */
    private static function sideLine(RoundedRectangle $shape, int $side): array
    {
        return [...$shape->arc($side, 0.5, 1.0), ...$shape->arc(($side + 1) % self::SIDES, 0.0, 0.5)];
    }

    /** @param list<float> $widths */
    private function paintDashes(RoundedRectangle $shape, array $widths, int $side, BorderEdge $edge): void
    {
        $width = $widths[$side];
        $line = self::sideLine($shape->inset(...self::scaled($widths, 0.5)), $side);
        $next = ($side + 1) % self::SIDES;
        $contours = $edge->style === 'dotted' && $width >= 2
            ? DashedLine::dots($line, $width)
            : DashedLine::dashes($line, $width, $edge->style === 'dotted', $shape->radii[$side][0] <= 0, $shape->radii[$next][0] <= 0);
        $this->canvas->fillPath($contours, $edge->color);
    }
}
