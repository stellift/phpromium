<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

interface OutlineSource
{
    /** @return list<list<array{int|float,int|float,bool}>> */
    public function contours(int $glyph): array;
}
