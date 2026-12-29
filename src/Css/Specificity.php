<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Specificity
{
    public const ID = 0x10000;
    public const CLASS_LIKE = 0x100;
    public const TYPE = 1;
    public const MAXIMUM = 0xffffff;

    /** @param list<Selector> $selectors */
    public static function highest(array $selectors): int
    {
        return $selectors === [] ? 0 : max(array_map(static fn(Selector $selector) => $selector->specificity, $selectors));
    }
}
