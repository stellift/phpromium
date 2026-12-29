<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class CollapsedMargin
{
    private float $positive = 0.0;
    private float $negative = 0.0;
    private float $quirky = 0.0;

    public function __construct(float $margin = 0.0)
    {
        $this->add($margin);
    }

    public static function of(Box $box, string $side, float $containerWidth): self
    {
        $margin = new self();
        $margin->addSide($box, $side, $containerWidth);

        return $margin;
    }

    public function addSide(Box $box, string $side, float $containerWidth): void
    {
        $length = $box->margin($side, $containerWidth);
        if ($length > 0 && $box->hasQuirkyMargin($side)) {
            $this->quirky = max($this->quirky, $length);
        } else {
            $this->add($length);
        }
    }

    private function add(float $margin): void
    {
        $this->positive = max($this->positive, $margin);
        $this->negative = min($this->negative, $margin);
    }

    public function merge(self $other): void
    {
        $this->add($other->positive);
        $this->add($other->negative);
        $this->quirky = max($this->quirky, $other->quirky);
    }

    public function value(): float
    {
        return max($this->positive, $this->quirky) + $this->negative;
    }

    public function withoutQuirky(): self
    {
        if ($this->quirky <= 0) {
            return $this;
        }
        $margin = clone $this;
        $margin->quirky = 0.0;

        return $margin;
    }
}
