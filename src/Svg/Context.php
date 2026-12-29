<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class Context
{
    /**
     * @param array<string,string> $style
     * @param list<Coverage> $clips
     */
    public function __construct(
        public readonly Matrix $matrix,
        public readonly array $style,
        public readonly float $opacity,
        public readonly array $clips,
    ) {}

    public function withMatrix(Matrix $matrix): self
    {
        return new self($matrix, $this->style, $this->opacity, $this->clips);
    }

    /** @param array<string,string> $style */
    public function withStyle(array $style): self
    {
        return new self($this->matrix, $style, $this->opacity, $this->clips);
    }
}
