<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\DecodedImage;

final class Layer
{
    private const MAX_PIXELS = 4_000_000;

    private static int $created = 0;

    private readonly string $key;

    /** @param array{w:int,h:int,rows:list<string>,alpha:bool} $image */
    private function __construct(private readonly int $left, private readonly int $top, private readonly array $image)
    {
        $this->key = 'svg-layer-' . self::$created++;
    }

    public static function render(Shape $shape): self
    {
        [$left, $top, $right, $bottom] = Contours::bounds($shape->contours);
        $left = (int) floor($left);
        $top = (int) floor($top);
        $width = max(1, (int) ceil($right) - $left);
        $height = max(1, min(intdiv(self::MAX_PIXELS, $width), (int) ceil($bottom) - $top));
        $coverage = (new Clip($shape->contours, $shape->isEvenOdd))->render($left, $top, $width, $height);
        $masks = array_map(static fn(Coverage $clip) => $clip->render($left, $top, $width, $height), $shape->clips);
        $rows = [];
        for ($y = 0; $y < $height; $y++) {
            $row = '';
            for ($x = 0; $x < $width; $x++) {
                $alpha = ord($coverage[$y][4 * $x]);
                foreach ($masks as $mask) {
                    $alpha = $alpha * ord($mask[$y][4 * $x]) / 255;
                }
                if ($alpha <= 0) {
                    $row .= "\0\0\0\0";
                    continue;
                }
                [$red, $green, $blue, $opacity] = $shape->paint->colorAt($left + $x + 0.5, $top + $y + 0.5);
                $row .= chr($red) . chr($green) . chr($blue) . chr((int) round($alpha * $opacity * $shape->opacity));
            }
            $rows[] = $row;
        }

        return new self($left, $top, DecodedImage::create($rows, true));
    }

    public function paint(Canvas $canvas, float $x, float $y): void
    {
        $canvas->drawImage($this->left + round($x), $this->top + round($y), $this->image['w'], $this->image['h'], $this->image, $this->key);
    }
}
