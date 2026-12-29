<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

final class SubtractGreenTransform implements Transform
{
    public function invert(array $pixels): array
    {
        $result = [];
        foreach ($pixels as $pixel) {
            $green = $pixel >> 8 & 0xff;
            $result[] = $pixel & 0xff00ff00 | ($pixel & 0xff00ff) + ($green << 16 | $green) & 0xff00ff;
        }

        return $result;
    }
}
