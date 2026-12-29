<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

final class PropertyKeys
{
    private const NOT_EMPTY = ['' => true];

    public static function ensureHash(string $key): bool
    {
        return isset(self::NOT_EMPTY[$key]);
    }
}
