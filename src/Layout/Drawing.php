<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Svg\Document;

final class Drawing
{
    private const MAX_CACHED = 256;

    /** @var array<string,Node> */
    private static array $parsed = [];

    public static function of(string $attributes, string $shapes): Node
    {
        if (count(self::$parsed) > self::MAX_CACHED) {
            self::$parsed = [];
        }
        $markup = "<svg xmlns=\"http://www.w3.org/2000/svg\" $attributes>$shapes</svg>";

        return self::$parsed[$markup] ??= Document::parse($markup)->root;
    }

    /** @param array{int,int,int,float} $color */
    public static function color(array $color): string
    {
        return 'rgba(' . implode(',', $color) . ')';
    }
}
