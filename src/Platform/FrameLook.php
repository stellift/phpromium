<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class FrameLook
{
    /**
     * @param array{int,int,int,float} $line the colour of the thin line around the window
     * @param float $shadow how dark the shadow is, from zero to one
     */
    public function __construct(public readonly array $line, public readonly float $shadow) {}

    public function resting(): self
    {
        return new self($this->line, $this->shadow / 2);
    }

    public function key(): string
    {
        return implode(':', [...$this->line, $this->shadow]);
    }
}
