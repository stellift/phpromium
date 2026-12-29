<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\Font;

final class TextRun
{
    /** @param array{int,int,int,float} $color */
    public function __construct(
        private readonly string $text,
        private readonly float $x,
        private readonly float $baseline,
        private readonly Font $font,
        private readonly float $size,
        private readonly float $letterSpacing,
        private readonly array $color,
    ) {}

    public function paint(Canvas $canvas, float $x, float $y): void
    {
        $canvas->drawText($x + $this->x, $y + $this->baseline, $this->text, $this->font, $this->size, $this->color, $this->letterSpacing);
    }
}
