<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11Shape
{
    private const RECTANGLES = 1;
    private const SET = 0;
    private const INPUT = 2;
    private const UNSORTED = 0;

    private readonly ?X11Extension $extension;

    public function __construct(X11Connection $connection, private readonly int $window)
    {
        $this->extension = X11Extension::find($connection, X11Extension::SHAPE);
    }

    public function acceptInput(int $left, int $top, int $width, int $height): void
    {
        $this->extension?->request(self::RECTANGLES, pack('CCCxVvv', self::SET, self::INPUT, self::UNSORTED, $this->window, 0, 0) . self::pack([[$left, $top, $width, $height]]));
    }

    /** @param list<array{int,int,int,int}> $rectangles left, top, width and height */
    public static function pack(array $rectangles): string
    {
        return implode('', array_map(static fn(array $rectangle) => pack('v4', ...$rectangle), $rectangles));
    }
}
