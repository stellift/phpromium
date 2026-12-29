<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Shaping;

interface Kerning
{
    /** @return float advance adjustment of the left glyph in font units */
    public function between(int $left, int $right): float;
}
