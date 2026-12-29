<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Graphics\Canvas;

final class Clip implements Coverage
{
    private const WHITE = [255, 255, 255, 1.0];
    private const BLACK = [0, 0, 0, 1.0];

    /** @param list<list<array{float,float}>> $contours */
    public function __construct(public readonly array $contours, private readonly bool $isEvenOdd) {}

    public function render(int $left, int $top, int $width, int $height): array
    {
        $canvas = new Canvas($width, $height);
        $canvas->fillRect(0, 0, $width, $height, self::BLACK);
        $contours = Contours::clipToBox($this->contours, [$left, $top, $left + $width, $top + $height]);
        if ($contours !== []) {
            $canvas->fillPath(Contours::translate($contours, -$left, -$top), self::WHITE, $this->isEvenOdd);
        }

        return $canvas->rows;
    }
}
