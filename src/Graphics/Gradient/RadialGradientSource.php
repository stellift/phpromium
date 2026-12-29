<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Gradient;

final class RadialGradientSource extends GradientSource
{
    /** @var ?list<float> */
    private ?array $horizontalSquares = null;

    public function __construct(
        int $width,
        int $height,
        ColorRamp $ramp,
        private readonly float $centerX,
        private readonly float $centerY,
        private readonly float $radiusX,
        private readonly float $radiusY,
    ) {
        parent::__construct($width, $height, $ramp);
    }

    protected function createRow(int $y): string
    {
        $this->horizontalSquares ??= array_map(fn(int $x) => (($x + 0.5 - $this->centerX) / $this->radiusX) ** 2, range(0, $this->width - 1));
        $verticalSquare = (($y + 0.5 - $this->centerY) / $this->radiusY) ** 2;
        $pixels = [];
        foreach ($this->horizontalSquares as $square) {
            $pixels[] = $this->ramp->at(sqrt($square + $verticalSquare));
        }

        return pack('V*', ...$pixels);
    }
}
