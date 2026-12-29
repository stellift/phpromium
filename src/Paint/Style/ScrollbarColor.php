<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Splitter;

final class ScrollbarColor
{
    private const LIGHT = [120, 120, 140, 0.6];
    private const DARK = [159, 159, 159, 1.0];

    /**
     * @param array<string,mixed> $style
     * @return array{int,int,int,float}
     */
    public static function of(array $style): array
    {
        $thumb = isset($style['scrollbar-color']) ? Splitter::split($style['scrollbar-color'], ' ')[0] ?? 'auto' : 'auto';

        return StyleColor::parse($thumb, $style['color'] ?? '') ?? (isset($style['used-color-scheme']) ? self::DARK : self::LIGHT);
    }
}
