<?php

declare(strict_types=1);

namespace Phpromium\Layout\Fragment;

use Phpromium\Layout\Box;
use Phpromium\Layout\Painting\EffectChain;

abstract class Fragment
{
    public float $x = 0.0;
    public float $y = 0.0;
    public float $pageX = 0.0;
    public float $pageY = 0.0;
    public ?EffectChain $effects = null;
    private bool $isPlaced = false;

    public function __construct(public readonly Box $box, public float $width, public float $height) {}

    public function moveTo(float $x, float $y): static
    {
        $placed = $this->isPlaced ? clone $this : $this;
        $placed->isPlaced = true;
        $placed->x = $x;
        $placed->y = $y;

        return $placed;
    }
}
