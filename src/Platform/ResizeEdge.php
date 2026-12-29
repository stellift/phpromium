<?php

declare(strict_types=1);

namespace Phpromium\Platform;

enum ResizeEdge: int
{
    case TopLeft = 0;
    case Top = 1;
    case TopRight = 2;
    case Right = 3;
    case BottomRight = 4;
    case Bottom = 5;
    case BottomLeft = 6;
    case Left = 7;

    public const REACH = 4;
    public const CORNER_REACH = 18;

    public static function between(bool $isTop, bool $isRight, bool $isBottom, bool $isLeft): self
    {
        return match (true) {
            $isTop && $isLeft => self::TopLeft,
            $isTop && $isRight => self::TopRight,
            $isBottom && $isLeft => self::BottomLeft,
            $isBottom && $isRight => self::BottomRight,
            $isTop => self::Top,
            $isBottom => self::Bottom,
            $isLeft => self::Left,
            default => self::Right,
        };
    }

    public function cursor(): Cursor
    {
        return match ($this) {
            self::TopLeft => Cursor::TopLeft,
            self::Top => Cursor::Top,
            self::TopRight => Cursor::TopRight,
            self::Right => Cursor::Right,
            self::BottomRight => Cursor::BottomRight,
            self::Bottom => Cursor::Bottom,
            self::BottomLeft => Cursor::BottomLeft,
            self::Left => Cursor::Left,
        };
    }
}
