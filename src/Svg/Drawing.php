<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Dom\Node;
use Phpromium\Graphics\Canvas;
use Phpromium\Svg\Text\TextRun;

final class Drawing
{
    /** @var array<int,Layer> */
    private array $layers = [];

    /** @param list<Shape|TextRun> $shapes */
    private function __construct(private readonly array $shapes) {}

    public static function compile(Node $svg, float $width, float $height): self
    {
        return new self($width > 0 && $height > 0 ? Compiler::compile($svg, $width, $height) : []);
    }

    public function paint(Canvas $canvas, float $x, float $y): void
    {
        foreach ($this->shapes as $index => $shape) {
            if ($shape instanceof TextRun) {
                $shape->paint($canvas, $x, $y);
                continue;
            }
            $color = $shape->paint->uniformColor();
            if ($color !== null && $shape->clips === []) {
                $color[3] *= $shape->opacity;
                $canvas->fillPath(Contours::translate($shape->contours, $x, $y), $color, $shape->isEvenOdd);
            } else {
                $this->layers[$index] ??= Layer::render($shape);
                $this->layers[$index]->paint($canvas, $x, $y);
            }
        }
    }
}
