<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Phpromium\Graphics\Variation\GlyphVariations;

interface OutlineSource
{
    /** @return list<list<array{int|float,int|float,bool}>> */
    public function contours(int $glyph): array;

    public function varied(GlyphVariations $variations): static;
}
