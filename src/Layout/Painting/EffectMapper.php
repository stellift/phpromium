<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Css\Viewport;
use Phpromium\Layout\Display\PushEffectItem;

final class EffectMapper
{
    public function __construct(private readonly float $scroll) {}

    /** @return array{float,float} */
    public function toPage(PushEffectItem $push, float $x, float $y): array
    {
        $x -= $push->scrollX;
        $y -= $push->scrollY;
        if ($push->transform !== null) {
            [$a, $b, $c, $d, $e, $f] = $push->transform;
            [$x, $y] = [$a * $x + $c * $y + $e, $b * $x + $d * $y + $f];
        }

        return [$x, $y + $this->verticalShift($push)];
    }

    /** @return ?array{float,float} */
    public function toContents(PushEffectItem $push, float $x, float $y): ?array
    {
        $y -= $this->verticalShift($push);
        if ($push->transform !== null) {
            [$a, $b, $c, $d, $e, $f] = $push->transform;
            $determinant = $a * $d - $b * $c;
            if (abs($determinant) < 1e-9) {
                return null;
            }
            [$x, $y] = [$x - $e, $y - $f];
            [$x, $y] = [($d * $x - $c * $y) / $determinant, ($a * $y - $b * $x) / $determinant];
        }
        if ($push->effects?->clip?->contains($x, $y) === false) {
            return null;
        }
        if ($push->clipRadii !== null
            && ($x < $push->x || $x >= $push->x + $push->width || $y < $push->y || $y >= $push->y + $push->height)) {
            return null;
        }

        return [$x + $push->scrollX, $y + $push->scrollY];
    }

    private function verticalShift(PushEffectItem $push): float
    {
        if ($push->isFixed) {
            return $this->scroll;
        }
        if ($push->sticky === null) {
            return 0.0;
        }
        $y = $push->y;
        if (isset($push->sticky['bottom'])) {
            $y = min($y, $this->scroll + Viewport::$height - $push->sticky['bottom'] - $push->height);
        }
        if (isset($push->sticky['top'])) {
            $y = min(max($y, $this->scroll + $push->sticky['top']), max($push->y, $push->sticky['limit']));
        }

        return $y - $push->y;
    }
}
