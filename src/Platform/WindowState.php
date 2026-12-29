<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class WindowState
{
    private const ALL_RESIZABLE = 0b10101010;
    private const ANY_TILED = 0b01010101;
    private const TOP_TILED = 0x01;
    private const TOP_RESIZABLE = 0x02;
    private const RIGHT_TILED = 0x04;
    private const RIGHT_RESIZABLE = 0x08;
    private const BOTTOM_TILED = 0x10;
    private const BOTTOM_RESIZABLE = 0x20;
    private const LEFT_TILED = 0x40;
    private const LEFT_RESIZABLE = 0x80;

    /** @param int $edges the bits of _GTK_EDGE_CONSTRAINTS */
    public function __construct(
        public readonly bool $isActive = true,
        public readonly bool $isMaximized = false,
        public readonly bool $isFullScreen = false,
        private readonly int $edges = self::ALL_RESIZABLE,
    ) {}

    public static function constraints(bool $isAcross, bool $isUpright): int
    {
        return ($isUpright ? self::TOP_TILED | self::BOTTOM_TILED : self::TOP_RESIZABLE | self::BOTTOM_RESIZABLE)
            | ($isAcross ? self::LEFT_TILED | self::RIGHT_TILED : self::LEFT_RESIZABLE | self::RIGHT_RESIZABLE);
    }

    public function isFloating(): bool
    {
        return !$this->isMaximized && !$this->isFullScreen && ($this->edges & self::ANY_TILED) === 0;
    }

    private function canMove(int $edge): bool
    {
        return !$this->isMaximized && !$this->isFullScreen && ($this->edges & $edge) !== 0;
    }

    public function edgeAt(int $x, int $y, int $width, int $height): ?ResizeEdge
    {
        $nearest = $this->sidesWithin(ResizeEdge::REACH, $x, $y, $width, $height);

        return $nearest === [false, false, false, false] ? null : ResizeEdge::between(...$this->sidesWithin(ResizeEdge::CORNER_REACH, $x, $y, $width, $height));
    }

    /** @return array{bool,bool,bool,bool} whether the top, right, bottom and left edge can be moved from a point */
    private function sidesWithin(int $reach, int $x, int $y, int $width, int $height): array
    {
        return [
            $y < $reach && $this->canMove(self::TOP_RESIZABLE),
            $x >= $width - $reach && $this->canMove(self::RIGHT_RESIZABLE),
            $y >= $height - $reach && $this->canMove(self::BOTTOM_RESIZABLE),
            $x < $reach && $this->canMove(self::LEFT_RESIZABLE),
        ];
    }
}
