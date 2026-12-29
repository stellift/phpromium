<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Gradient;

final class LinearGradientSource extends GradientSource
{
    private const PARALLEL = 1e-6;
    private const MAX_STRIP = 60000;

    private readonly float $stepX;
    private readonly float $stepY;
    private readonly float $start;
    private ?string $strip = null;

    public function __construct(int $width, int $height, ColorRamp $ramp, float $directionX, float $directionY, float $length)
    {
        parent::__construct($width, $height, $ramp);
        $this->stepX = $directionX / $length;
        $this->stepY = $directionY / $length;
        $this->start = 0.5 - ($width / 2 - 0.5) * $this->stepX - ($height / 2 - 0.5) * $this->stepY;
    }

    protected function createRow(int $y): string
    {
        if (abs($this->stepX) * $this->width < self::PARALLEL) {
            return str_repeat(pack('V', $this->ramp->at($this->start + $y * $this->stepY)), $this->width);
        }
        $slant = $this->stepY / $this->stepX;
        $reach = (int) ceil(abs($slant) * $this->height);
        if ($reach > self::MAX_STRIP) {
            return $this->sample($this->start + $y * $this->stepY, $this->width);
        }
        $base = $slant < 0 ? $reach : 0;
        $this->strip ??= $this->sample($this->start - $base * $this->stepX, $this->width + $reach + 1);

        return substr($this->strip, ($base + (int) round($y * $slant)) * 4, $this->width * 4);
    }

    private function sample(float $position, int $count): string
    {
        $pixels = [];
        for ($index = 0; $index < $count; $index++) {
            $pixels[] = $this->ramp->at($position + $index * $this->stepX);
        }

        return pack('V*', ...$pixels);
    }
}
