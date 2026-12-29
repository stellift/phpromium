<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Gradient;

final class ConicGradientSource extends GradientSource
{
    public function __construct(
        int $width,
        int $height,
        ColorRamp $ramp,
        private readonly float $centerX,
        private readonly float $centerY,
        private readonly float $startTurn,
    ) {
        parent::__construct($width, $height, $ramp);
    }

    protected function createRow(int $y): string
    {
        $rise = $this->centerY - $y - 0.5;
        $pixels = [];
        for ($x = 0; $x < $this->width; $x++) {
            $turn = atan2($x + 0.5 - $this->centerX, $rise) / (2 * M_PI) - $this->startTurn;
            $pixels[] = $this->ramp->at($turn - floor($turn));
        }

        return pack('V*', ...$pixels);
    }
}
