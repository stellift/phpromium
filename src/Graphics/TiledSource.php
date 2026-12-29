<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class TiledSource implements PixelSource
{
    /** @var array<int,string> */
    private array $rows = [];

    public function __construct(
        private readonly PixelSource $tile,
        private readonly int $width,
        private readonly int $height,
        private readonly int $offsetX,
        private readonly int $offsetY,
        private readonly int $periodX,
        private readonly int $periodY,
    ) {}

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function isOpaque(): bool
    {
        return $this->tile->isOpaque() && $this->periodX <= $this->tile->width() && $this->periodY <= $this->tile->height();
    }

    public function row(int $y): string
    {
        $tileRow = self::positiveModulo($y - $this->offsetY, $this->periodY);

        return $this->rows[$tileRow] ??= $this->repeatRow($tileRow);
    }

    private function repeatRow(int $tileRow): string
    {
        if ($tileRow >= $this->tile->height()) {
            return str_repeat("\0", $this->width * 4);
        }
        $period = str_pad(substr($this->tile->row($tileRow), 0, $this->periodX * 4), $this->periodX * 4, "\0");
        $shift = self::positiveModulo(-$this->offsetX, $this->periodX);

        return substr(str_repeat($period, intdiv($this->width + $shift, $this->periodX) + 1), $shift * 4, $this->width * 4);
    }

    private static function positiveModulo(int $value, int $divisor): int
    {
        return ($value % $divisor + $divisor) % $divisor;
    }
}
